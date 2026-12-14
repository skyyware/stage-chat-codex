import argparse
import base64
from concurrent.futures import ThreadPoolExecutor
import hashlib
import http.server
import json
import os
from pathlib import Path
import shutil
import sqlite3
import subprocess
import tempfile
import threading
import uuid


def run(binary, php, model, service_tier, reasoning_effort, model_catalog_path, concurrency, provider_error, image, diagnostics=False, provider_status=400, live_search=False, search_event="completed"):
    package = Path(__file__).resolve().parent.parent
    runtime = package / ".runtime"
    runtime.mkdir(mode=0o700, exist_ok=True)
    markers = {"stage-request-" + uuid.uuid4().hex: "stage-response-" + uuid.uuid4().hex for _ in range(concurrency)}
    captured = []
    searches = []
    search_statuses = []
    failures = []
    navigation = {
        "open-reference": {"open": [{"ref_id": "turn0search0"}]},
        "open-url": {"open": [{"ref_id": "https://example.com/item"}]},
        "find-reference": {"find": [{"ref_id": "turn0search0", "pattern": "Synthetic"}]},
        "find-url": {"find": [{"ref_id": "https://example.com/item", "pattern": "Synthetic"}]},
        "navigation-failed": {"open": [{"ref_id": "turn0search0"}]},
        "navigation-missing-results": {"open": [{"ref_id": "turn0search0"}]},
    }

    def commands_for(criterion):
        if search_event == "reference-only":
            return [{"open": [{"ref_id": "turn0search0"}]}]
        commands = [{"search_query": [{"q": criterion}]}]
        if search_event in navigation:
            commands.append(navigation[search_event])
        return commands

    class Handler(http.server.BaseHTTPRequestHandler):
        def log_message(self, *args):
            pass

        def do_POST(self):
            try:
                size = int(self.headers.get("Content-Length", 0))
                if not 0 < size <= 1048576 or self.headers.get("Content-Encoding"):
                    raise ValueError("Unexpected request encoding or size")
                request = json.loads(self.rfile.read(size))
                matching = [value for key, value in markers.items() if key in json.dumps(request)]
                if len(matching) != 1:
                    raise ValueError("Missing or cross-request source context")
                response_marker = matching[0]
                if self.path.endswith('/alpha/search'):
                    searches.append(request)
                    is_navigation = "open" in request.get("commands", {}) or "find" in request.get("commands", {})
                    status = 503 if search_event == "failed" or search_event == "navigation-failed" and is_navigation else 200
                    search_statuses.append(status)
                    self.send_response(status)
                    self.send_header("Content-Type", "application/json")
                    self.end_headers()
                    output = response_marker if search_event == "empty" else "turn0search0 | Synthetic item | " + response_marker + " | https://example.com/item"
                    receipt = {"encrypted_output": "synthetic", "output": output}
                    if search_event != "missing-results" and not (search_event == "navigation-missing-results" and is_navigation):
                        receipt["results"] = [] if search_event == "empty" else [{"type": "text_result", "ref_id": "turn0search0",
                            "url": "https://example.com/item", "title": "Synthetic item", "snippet": response_marker}]
                    self.wfile.write(json.dumps(receipt).encode())
                    return
                captured.append(request)
                if provider_error:
                    self.send_response(provider_status)
                    self.send_header("Content-Type", "application/json")
                    self.end_headers()
                    self.wfile.write(json.dumps({"error": {
                        "message": response_marker,
                        "type": "invalid_request_error",
                        "code": "unsupported_service_tier" if service_tier is not None else "fixture_error",
                    }}).encode())
                    return
                message = {
                    "id": "msg_probe",
                    "type": "message",
                    "role": "assistant",
                    "status": "completed",
                    "content": [{"type": "output_text", "text": json.dumps({"answer": response_marker}), "annotations": []}],
                }
                response = {
                    "id": "resp_probe",
                    "object": "response",
                    "status": "completed",
                    "output": [message],
                    "usage": {"input_tokens": 10, "output_tokens": 10, "total_tokens": 20},
                }
                events = [
                    ("response.created", {"response": {"id": "resp_probe", "status": "in_progress"}}),
                    ("response.output_item.added", {"output_index": 0, "item": dict(message, content=[])}),
                    ("response.output_text.delta", {"item_id": "msg_probe", "output_index": 0, "content_index": 0, "delta": message["content"][0]["text"]}),
                    ("response.output_item.done", {"output_index": 0, "item": message}),
                    ("response.completed", {"response": response}),
                ]
                completed_calls = sum(item.get("type") == "function_call_output" for item in request.get("input", []))
                criterion = next(key for key in markers if key in json.dumps(request))
                commands = commands_for(criterion)
                if live_search and search_event.startswith("hosted-"):
                    for _, body in events:
                        if "output_index" in body:
                            body["output_index"] = 1
                    search = {"id": "ws_probe", "type": "web_search_call", "status": search_event.removeprefix("hosted-"),
                              "action": {"type": "search", "query": "synthetic public criterion"}, "results": []}
                    response["output"].insert(0, search)
                    events.insert(1, ("response.output_item.added", {"output_index": 0, "item": dict(search, status="in_progress")}))
                    events.insert(2, ("response.output_item.done", {"output_index": 0, "item": search}))
                elif live_search and not provider_error and search_event != "absent" and completed_calls < len(commands):
                    call = {"id": "fc_probe_" + str(completed_calls), "type": "function_call", "call_id": "ws_probe_" + str(completed_calls), "namespace": "web", "name": "run",
                            "arguments": json.dumps(commands[completed_calls])}
                    response["output"] = [call]
                    events = [("response.created", {"response": {"id": "resp_probe", "status": "in_progress"}}),
                              ("response.output_item.added", {"output_index": 0, "item": dict(call, arguments="")}),
                              ("response.output_item.done", {"output_index": 0, "item": call}),
                              ("response.completed", {"response": response})]
                self.send_response(200)
                self.send_header("Content-Type", "text/event-stream")
                self.end_headers()
                for kind, body in events:
                    self.wfile.write(("event: " + kind + "\ndata: " + json.dumps(dict(type=kind, **body)) + "\n\n").encode())
                self.wfile.flush()
            except Exception as error:
                failures.append(type(error).__name__)
                self.send_error(500)

    with tempfile.TemporaryDirectory(prefix="wire-", dir=runtime) as temporary:
        root = Path(temporary)
        (root / "work").mkdir(mode=0o700)
        (root / "codex").mkdir(mode=0o700)
        (root / "codex" / "config.toml").write_text('developer_instructions = "UNEXPECTED_USER_CONFIG_SENTINEL"\n')
        version = subprocess.check_output([binary, "--version"], text=True, timeout=5, cwd=root / "work",
                                          env={"CODEX_HOME": str(root / "codex"), "PATH": os.environ["PATH"]},
                                          stderr=subprocess.DEVNULL).strip()
        schema = json.loads((package / "tests" / "fixtures" / "answer.json").read_text())
        specifications = []
        image_digests = {}
        for index, request_marker in enumerate(markers):
            arguments = [
                php, str(package / "tests" / "wire-command.php"), binary, str(root), model, request_marker,
            ]
            arguments.extend([service_tier or "", reasoning_effort, model_catalog_path or ""])
            if image:
                arguments.extend([str(root / ("image-" + str(index) + ".jpg")), str(index * 8)])
            else:
                arguments.extend(["", ""])
            arguments.extend(["live" if live_search else "", version])
            specification = json.loads(subprocess.check_output(arguments, timeout=10))
            if request_marker in json.dumps(specification["command"]):
                raise RuntimeError("Conversation leaked into arguments")
            specifications.append(specification)
            image_digests[request_marker] = specification["image_sha256"]

        if image and len(set(image_digests.values())) != concurrency:
            raise RuntimeError("Synthetic image fixtures must differ between requests")

        server = http.server.ThreadingHTTPServer(("127.0.0.1", 0), Handler)
        server_thread = threading.Thread(target=server.serve_forever, daemon=True)
        server_thread.start()
        overrides = {
            "model_provider": "stage_probe",
            "model_providers.stage_probe.name": "Local synthetic probe",
            "model_providers.stage_probe.base_url": "http://127.0.0.1:" + str(server.server_port),
            "model_providers.stage_probe.wire_api": "responses",
            "model_providers.stage_probe.requires_openai_auth": False,
            "model_providers.stage_probe.request_max_retries": 0,
            "model_providers.stage_probe.stream_max_retries": 0,
        }
        if live_search:
            overrides["model_providers.stage_probe.supports_standalone_web_search"] = True
        def complete(specification):
            command = specification["command"][:-1]
            for key, value in overrides.items():
                command.extend(["-c", key + "=" + json.dumps(value)])
            command.append("-")
            return subprocess.run(command, input=specification["input"], text=True, capture_output=True,
                                  cwd=root / "work", env=specification["environment"], timeout=25)

        try:
            with ThreadPoolExecutor(max_workers=concurrency) as pool:
                results = list(pool.map(complete, specifications))
        finally:
            server.shutdown()
            server.server_close()
            server_thread.join(timeout=2)

        expects_search = live_search and not provider_error and search_event != "absent" and not search_event.startswith("hosted-")
        expected_calls = len(commands_for(next(iter(markers)))) if expects_search else 0
        expected_requests = concurrency * (1 + expected_calls)
        if failures or len(captured) != expected_requests:
            raise RuntimeError("Unexpected synthetic request count: " + json.dumps({"captured": len(captured), "searches": len(searches), "errors": failures, "exit_codes": [r.returncode for r in results]}))
        for result, response_marker in zip(results, markers.values()):
            expected_failure = provider_error
            if (result.returncode == 0) == expected_failure:
                raise RuntimeError("Unexpected CLI exit status " + str(result.returncode))
            if response_marker not in result.stdout and not expected_failure:
                raise RuntimeError("Expected answer or provider failure missing")
            if any(other in result.stdout for other in markers.values() if other != response_marker):
                raise RuntimeError("Cross-request answer leakage")
            decoded = json.loads(subprocess.check_output(
                [php, str(package / "tests" / "wire-response.php"), "diagnostics" if diagnostics else "", "live" if live_search else ""],
                input=result.stdout, text=True, timeout=5,
            ))
            expected = {"status": "failure", "reason": "unavailable"} if provider_error else {
                "status": "complete", "answer_sha256": hashlib.sha256(response_marker.encode()).hexdigest(),
            }
            if live_search and not provider_error:
                if search_event in ["completed", "empty", "open-reference", "open-url", "find-reference", "find-url"]:
                    expected["completed_searches"] = 1
                else:
                    expected = {"status": "failure", "reason": "invalid_response"}
            if diagnostics and expected["status"] == "failure":
                expected.update(failure_class=None, provider_http_status=None)
                if provider_error:
                    classes = {400: "unknown", 401: "authentication", 403: "permission_denied", 429: "rate_limit", 503: "provider_service"}
                    expected.update(failure_class=classes[provider_status], provider_http_status=None if provider_status == 400 else provider_status)
            if decoded != expected:
                shapes = []
                for line in result.stdout.splitlines():
                    event = json.loads(line)
                    item = event.get("item", {})
                    shapes.append({"event": event.get("type"), "item": item.get("type"),
                                   "keys": sorted(item), "action": item.get("action", {}).get("type")})
                raise RuntimeError("Connector could not decode the CLI response: " + json.dumps({"decoded": decoded, "events": shapes}))
        image_payloads = []
        for request in captured:
            if request.get("model") != model:
                raise RuntimeError("Requested model changed")
            if request.get("service_tier") != ("priority" if service_tier == "fast" else service_tier):
                raise RuntimeError("Requested service tier changed: " + json.dumps({"requested": service_tier, "observed": request.get("service_tier")}))
            if request.get("reasoning", {}).get("effort") != reasoning_effort:
                raise RuntimeError("Reasoning effort changed")
            if request.get("store") is not False:
                raise RuntimeError("Provider response storage enabled")
            output = request.get("text", {}).get("format", {})
            if output.get("type") != "json_schema" or output.get("strict") is not True or output.get("schema") != schema:
                raise RuntimeError("Static response schema changed")
            tools = request.get("tools", []) + [tool for item in request.get("input", [])
                                               if item.get("type") == "additional_tools" for tool in item.get("tools", [])]
            if live_search:
                if len(tools) != 1 or tools[0].get("type") != "namespace" or tools[0].get("name") != "web" or [(t.get("type"), t.get("name")) for t in tools[0].get("tools", [])] != [("function", "run")]:
                    raise RuntimeError("Expected only live web search: " + json.dumps([
                        {"type": tool.get("type"), "name": tool.get("name"), "children": [child.get("name") for child in tool.get("tools", [])]}
                        for tool in tools]))
            elif tools:
                raise RuntimeError("Tools enabled in the standard profile")
            encoded = json.dumps(request)
            if "UNEXPECTED_USER_CONFIG_SENTINEL" in encoded:
                raise RuntimeError("User configuration reached the model")
            if not any(marker in encoded for marker in markers):
                raise RuntimeError("Source context missing")
            for item in request.get("input", []):
                if item.get("role") in ("system", "developer") and any(marker in json.dumps(item) for marker in markers):
                    raise RuntimeError("Source context promoted to trusted instructions")
            attachments = [(item.get("role"), part) for item in request.get("input", [])
                           for part in item.get("content", []) if isinstance(part, dict) and part.get("type") == "input_image"]
            if len(attachments) != (1 if image else 0):
                raise RuntimeError("Unexpected image attachment count")
            for role, attachment in attachments:
                url = attachment.get("image_url", "")
                prefix = "data:image/jpeg;base64,"
                if role != "user" or not url.startswith(prefix):
                    raise RuntimeError("Image was not supplied as untrusted JPEG data")
                payload = url[len(prefix):]
                digest = hashlib.sha256(base64.b64decode(payload, validate=True)).hexdigest()
                marker = next(marker for marker in markers if marker in encoded)
                if digest != image_digests[marker]:
                    raise RuntimeError("Image content changed or crossed requests")
                image_payloads.append(payload)
        for search in searches:
            if search.get("settings", {}).get("external_web_access") is not True:
                raise RuntimeError("Search did not request live web access")
            if search.get("settings", {}).get("allowed_callers") != ["direct"] or search.get("model") != model:
                raise RuntimeError("Search caller or model changed")
        for criterion in markers:
            observed = [search.get("commands") for search in searches if criterion in json.dumps(search)]
            if observed != (commands_for(criterion) if expects_search else []):
                raise RuntimeError("Search and navigation sequence changed")
        if len(searches) != concurrency * expected_calls:
            raise RuntimeError("Unexpected number of search endpoint calls")
        for file in root.rglob("*"):
            if file.is_file() and not file.is_symlink():
                data = file.read_bytes()
                if any(marker.encode() in data for marker in [*markers, *markers.values()]):
                    raise RuntimeError("Conversation marker persisted in " + str(file.relative_to(root)))
                if root / "codex" in file.parents and any(payload.encode() in data or base64.b64decode(payload) in data for payload in image_payloads):
                    raise RuntimeError("Image content persisted in CLI home")
        content_tables = {"threads", "logs", "stage1_outputs", "queued_items", "queued_thread_revisions", "thread_goals"}
        for file in (root / "codex").glob("*.sqlite"):
            connection = sqlite3.connect("file:" + str(file) + "?mode=rw", uri=True)
            try:
                connection.execute("PRAGMA query_only=ON")
                tables = {row[0] for row in connection.execute("SELECT name FROM sqlite_master WHERE type='table'")}
                for table in tables & content_tables:
                    if connection.execute('SELECT count(*) FROM "' + table + '"').fetchone()[0] != 0:
                        raise RuntimeError("Unexpected content rows in " + file.name + "/" + table)
            except sqlite3.Error as error:
                raise RuntimeError("Cannot inspect " + file.name + ": " + str(error)) from error
            finally:
                connection.close()
        print(json.dumps({"cli": version, "model": model, "service_tier": captured[0].get("service_tier"),
                          "reasoning_effort": captured[0].get("reasoning", {}).get("effort"), "requests": len(captured), "tools": 1 if live_search else 0,
                          "live_search": live_search, "search_event": search_event if live_search else None,
                          "response_storage": False, "content_markers_on_disk": 0, "content_rows": 0, "concurrency": concurrency,
                          "connector_decoder": "verified",
                          "connector_result": expected["status"],
                          "completed_searches": expected.get("completed_searches"),
                          "search_endpoint_calls": len(searches),
                          "diagnostics": diagnostics,
                          "responses_fixture_http_status": provider_status if provider_error else 200,
                          "search_fixture_http_statuses": sorted(set(search_statuses)),
                          "images_per_request": 1 if image else 0,
                          "image_content": "verified" if image else "absent",
                          "scenario": "provider-error" if provider_error else search_event if live_search else "success", "provider": "local synthetic fixture"}))


parser = argparse.ArgumentParser()
parser.add_argument("--binary", default=shutil.which("codex"), required=shutil.which("codex") is None)
parser.add_argument("--php", default=shutil.which("php"), required=shutil.which("php") is None)
parser.add_argument("--model", required=True)
parser.add_argument("--service-tier", choices=["fast", "ultrafast"])
parser.add_argument("--reasoning-effort", choices=["none", "minimal", "low", "medium", "high", "max"], default="low")
parser.add_argument("--model-catalog", type=os.path.abspath)
parser.add_argument("--concurrency", type=int, choices=range(1, 4), default=1)
parser.add_argument("--image", action="store_true")
parser.add_argument("--diagnostics", action="store_true")
parser.add_argument("--web-search", action="store_true")
parser.add_argument("--search-event", choices=["completed", "empty", "absent", "failed", "missing-results", "hosted-completed", "hosted-failed", "open-reference", "open-url", "find-reference", "find-url", "reference-only", "navigation-failed", "navigation-missing-results"], default="completed")
arguments = parser.parse_args()
for status in ([200, 400, 401, 403, 429, 503] if arguments.diagnostics else [200, 400]):
    run(os.path.abspath(arguments.binary), os.path.abspath(arguments.php), arguments.model, arguments.service_tier, arguments.reasoning_effort, arguments.model_catalog, arguments.concurrency, status != 200, arguments.image, arguments.diagnostics, status, arguments.web_search, arguments.search_event)
