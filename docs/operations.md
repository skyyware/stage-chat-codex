# Operating the Codex connector

Run chat under a dedicated, unprivileged service identity. Keep its Codex home,
empty working directory and static schema outside the document root, uploads
and application caches. Never pass an entire developer home to a web process.
Use an account and service plan approved for the application.

Point `Options::$binary` at a direct, version-pinned executable owned by the
host administrator. A global command may be a wrapper that changes users,
homes or environment variables. A version string alone cannot detect that.
Verify the real executable and run the probe under the same service identity
as PHP. The paths below assume `/opt/codex/0.159.3/codex`; use the actual
verified installation path on your host.

Model metadata can offer execution or agent tools despite disabled feature
flags. Check both top-level `tools` and Responses Lite
`input[type=additional_tools].tools` for the exact deployed selection. The
[fixed Astra planning catalogs](#live-search-verification) allow tool-free
requests. Select the matching catalog explicitly when configuring `Codex`.
The historical matrices below checked only top-level tools. Their other
observations still apply, but they do not establish absence of tools in the
second location. The probe now checks both.

## Authentication and files

For a service account named `stagechat`, prepare the directories during host
provisioning. Replace these example paths to match the owning application.

```sh
sudo install -d -o stagechat -g stagechat -m 0700 /srv/stage-chat/codex /srv/stage-chat/work
sudo -u stagechat env CODEX_HOME=/srv/stage-chat/codex /opt/codex/0.159.3/codex login --device-auth
sudo -u stagechat env CODEX_HOME=/srv/stage-chat/codex /opt/codex/0.159.3/codex login status
```

A human completes the sign-in. Credentials stay in this service's private home.
Do not commit them, copy personal configuration, put credentials in command
arguments or grant a web process access to a developer's Codex directory.
Keep `auth.json`, when present, readable only by the service account. The package
does not provision accounts, copy credentials or change permissions for you.

Both directories must have mode 0700. The working directory must be empty.
The schema must be an absolute readable path, at most 64 KiB, with a root JSON
object type. Deploy it with code; never generate it from visitor input.
PHP must permit `proc_open` and access these paths. Give the web server and PHP
worker longer deadlines than the configured connector timeout, including time
to render an error. The default connector deadline is 25 seconds.

The monotonic process deadline is shared by the version check and completion.
Options and catalog validation precede it. A cancellation callback is checked
before spawning and during nonblocking pipe polling; it must not block. On
failure, timeout or cancellation, cleanup terminates the direct child with
SIGTERM, waits up to 200 ms, then uses SIGKILL if necessary and reaps it.
Operating-system cleanup can extend elapsed time beyond the configured deadline.
The connector does not supervise descendants or survive an external SIGKILL
of its PHP parent. Multi-call workflows need their own overall deadline and
remaining budget for each call, including cleanup.

Use an application concurrency limit before starting the CLI. Every request
launches a process and occupies a PHP worker until completion. The application
owns rate limits and admission control. If using a client-disconnect callback,
ensure the PHP request remains alive long enough to run connector cleanup;
PHP buffering can delay when `connection_aborted()` observes a disconnect.

Three concurrent requests may share one dedicated Codex home and empty working
directory. Each request has its own process and stdin/stdout pipes. Local probes
verified this setup with a fresh shared metadata database, including provider
errors. Three authenticated synthetic `gpt-6-luna` completions also returned
their own distinct answers in 3.93 to 5.68 seconds. No content markers remained
in the CLI home. This does not exercise an expired-credential refresh race or
establish capacity beyond three workers. Repeat the three-request probe on the
deployment host before using this arrangement there.

## Image lifecycle

`Codex::complete($request, image: new JpegImage($jpegBytes))` attaches one JPEG
through the CLI's `--image` option. The `view_image` feature remains disabled.
Verify the effective tool declarations for the selected model as described
above. The model receives the image as untrusted user input.
The existing text-only command and stdin format remain unchanged.

The value object checks a 4 MiB encoded-byte limit, a 4096-pixel side limit,
a 4,194,304-pixel total limit and successful GD decoding. Image callers need
PHP's GD extension; existing text callers do not. Validation happens when
constructing `JpegImage`, outside the completion's process deadline. The
application owns any stricter upload limits, metadata removal, frame extraction,
resizing, and selection of content approved for the provider.

After checking the CLI version, the connector creates a random mode-0700
directory in PHP's `sys_get_temp_dir()` and writes a mode-0600 `input.jpg`.
Only this generated path is passed in command arguments. Images do not enter
the empty working directory or Codex home. Give the service an appropriate
off-web, off-backup temporary location through its PHP configuration or `TMPDIR`.
Budget space for at most one 4 MiB image per admitted request.

The file and directory are removed after success, provider errors, malformed
output, cancellation and timeout, after direct-child cleanup. A file creation,
write or cleanup failure reports `Unavailable` without exposing its content.
An OS kill, PHP crash or power loss can bypass cleanup. The application owns
recovery of abandoned files in its private runtime and must avoid removing
files belonging to active requests. This package starts no cleanup job.

The original JPEG bytes, including any embedded metadata, reach the provider.
Do not log the object, byte string, temporary file, raw event stream or traces.
The CLI still has its documented metadata behavior. Neither local cleanup nor
`store: false` establishes zero retention by the provider or host.

Run the wire probe with `--image` under the deployed identity using default
and Fast tiers. It sends synthetic color panels to a local test server, checks
exact image bytes and request isolation, and checks for retained image content
in the temporary CLI home. It uses no authenticated account and cannot prove
visual understanding or entitlement. Before enabling real image input, separately
verify the application's approved account with a synthetic image and its actual
answer schema. Never borrow another service's credentials for this check.

On 17 November 2026, text and image wire matrices passed on macOS with CLI
0.167.0 and Linux with CLI 0.159.3, PHP 8.4.27 and Luna/Low. Each host checked
default and Fast tiers, success and rejection, and three concurrent requests.
The 48 synthetic requests preserved exact selection, had empty top-level tool lists, sent
`store: false`, and left no content markers or known conversation rows.
The nested `additional_tools` list was not checked in this historical matrix.
Image cases also preserved each request's exact JPEG bytes and left no image
payloads in the CLI home. Linux used an isolated unprivileged identity; deployment
identity and authenticated image acceptance remain application checks.

The PHP subprocess tests verify mode-0700 directories, mode-0600 image files,
exact bytes, an unchanged empty working directory, child reaping and file
removal for success, failure, malformed output, timeout and cancellation.

## Fast Mode

The application selects `model: 'gpt-6.1-sol', serviceTier: 'fast'` in `Options`.
The connector supplies `service_tier="fast"` and `features.fast_mode=true` to the
CLI. Codex translates that choice to the provider request value `priority`.
`reasoningEffort` remains a separate option; reducing reasoning is not Fast Mode.
The default `serviceTier: null` preserves the previous command profile. No
provider-specific setting is added to the `Stage\Chat\Connector` contract.

The [Codex speed documentation](https://learn.chatgpt.com/docs/agent-configuration/speed)
and [configuration reference](https://learn.chatgpt.com/docs/config-file/config-reference)
describe this mapping and its availability. Fast Mode depends on model, account,
client and workspace access. It consumes more usage than Standard mode.
Check the account's current terms in the speed documentation.
No account or subscription changes are performed by this package.

An invalid local tier fails at configuration time. A provider rejection becomes
the existing content-free failure; the connector never substitutes Luna, another
model or another tier. The supported completion interface returns answer text
without provider-confirmed model or served-tier metadata. Request verification and a successful completion
therefore establish that Fast was requested and the account completed the call,
not a latency guarantee or an independent audit of provider scheduling.

### Verified behavior

The 0.2 profile was checked with the direct Codex CLI 0.159.3 executable.
Default and Fast synthetic wire probes passed at three concurrent requests,
for success and provider rejection. Fast sent `priority`; the default sent
no tier. Both kept the selected model and `low` reasoning effort, had empty
top-level tool lists, and sent `store: false`. Nested `additional_tools` was
not checked. A rejected Fast tier produced no fallback call.
Known conversation tables were empty and no content markers remained in the
isolated CLI home. CLI metadata files were expected.

Authenticated synthetic calls confirmed JSON completion with GPT-6.1 Sol and
explicit Fast. These small samples establish the tested request profile and
completion, not production capacity, a latency percentile, source correctness,
or provider retention. The interface does not report the provider's served
model or tier. Verify the real application and host separately after a runtime
change; keep that evidence with the application.

## Reasoning and Ultrafast

Set `model: 'gpt-6-astra', reasoningEffort: 'max'` to request Max reasoning.
Keep `serviceTier: null` for the default tier or select `serviceTier: 'fast'`.
Reasoning and speed are independent; the existing default remains `low`.
Use a reasoning level advertised by the selected model and verify its exact
request value with `--reasoning-effort` in the wire probe.

For Ultrafast, select `serviceTier: 'ultrafast'` and supply
`modelCatalogPath: '/srv/stage-chat/models.json'`. The catalog must advertise
the exact selected model, reasoning effort and `ultrafast` tier. Fast maps
to the catalog's `priority` tier. Supplying a catalog also checks the selected
model and reasoning for default and Fast requests. Without a catalog, existing
default and Fast behavior is unchanged and Ultrafast is rejected locally.

The path must be absolute, readable, a regular file rather than a symlink,
at most 4 MiB, and not writable by group or other users. Keep it outside the
document root and uploads, under trusted application control. Use a static
snapshot: the connector rechecks before starting any CLI process. A catalog
that becomes missing or loses support produces a content-free `Unavailable`
failure. The CLI reads the supplied file through `model_catalog_json`;
the connector does not select a tier from a mutable home cache implicitly.

Obtain the complete model records from the intended account's genuine CLI
catalog after that account has been approved for the application. The following
export preserves `models` and excludes the cache's account identity fields.
It creates a new file; use a new deployment filename when refreshing a snapshot.

```sh
python3 -B - /srv/stage-chat/codex/models_cache.json /srv/stage-chat/models.json <<'PY'
import json
import os
from pathlib import Path
import sys

models = json.loads(Path(sys.argv[1]).read_text())["models"]
descriptor = os.open(sys.argv[2], os.O_WRONLY | os.O_CREAT | os.O_EXCL, 0o600)
with os.fdopen(descriptor, "w") as output:
    json.dump({"models": models}, output)
PY
```

The application owns catalog provenance. The connector validates the file and
advertised capabilities; it cannot authenticate the catalog's issuer or prove
account entitlement. Do not commit an account's catalog to the package.
An existing auth file, `login status`, or a catalog snapshot does not prove
successful provider authentication. Run the genuine-catalog wire probe, then
an explicitly authorized synthetic provider completion under the approved
service identity before serving application requests.

On 2 October 2026, earlier service-home catalog snapshots omitted Ultrafast,
and a direct request without an advertised tier silently omitted
`service_tier`, including with the Fast feature disabled. A separate account's
genuine metadata advertised Astra Max and Ultrafast. In an isolated probe,
a native-cache copy did not select the tier; the explicit catalog path sent
the exact `ultrafast` value. These checks establish catalog-dependent request
behavior, not successful authentication or availability across accounts.

Reasoning `ultra` is a separate mode that the tested catalogs describe as
automatic task delegation. It remains rejected in this stateless connector.

The 0.2.2 wire matrix passed on macOS with direct CLI 0.160.0 and on Linux
with direct CLI 0.159.3 under the application's unprivileged service identity.
The tested source and schema matched the package checkout. It uses Sol/Low
and Astra/Max, each with the default and Fast
tiers. It checks success and provider rejection at three concurrent requests,
exact model, reasoning and tier, empty top-level tool lists, `store: false`, no retained content
markers and empty known conversation tables. These are synthetic provider
checks; they do not establish Max latency or authenticated provider acceptance.
The nested `additional_tools` list was not checked in this historical matrix.

The 0.2.3 matrix also passed with a models-only export of genuine catalog
metadata. Both tested hosts ran Sol/Low without a catalog using default and
Fast, plus Astra/Max with the explicit catalog using default, Fast and Ultrafast.
All 60 synthetic requests preserved exact selection, had empty top-level tool lists, sent
`store: false`, and left no content markers or known conversation rows. Successful
and rejected responses passed at three concurrent requests. No paid provider
completion or account change was part of this package verification.
The nested `additional_tools` list was not checked in this historical matrix.

### CLI 0.167.0 compatibility

On 13 November 2026, the unchanged profile passed on macOS with the direct
Codex CLI 0.167.0 executable, PHP 8.4.27 and GPT-6 Luna/Low. The default and
Fast tiers each passed success and provider-rejection cases at three concurrent
requests. All twelve synthetic requests preserved the model and reasoning,
had empty top-level tool lists, sent `store: false`, and left no request or answer markers
or known conversation rows. Fast sent `priority`.
The nested `additional_tools` list was not checked in this historical matrix.

The probe also passes the real CLI event stream through the connector's
`Events` decoder, checking the answer digest or sanitized failure category.
These checks use a local synthetic provider and isolated temporary directories;
they establish neither authentication nor provider entitlement, latency or
dictionary correctness. Existing authenticated service homes were not used.
The package's fake-CLI tests cover accepted and rejected versions, cancellation,
blocked stdin, output bounds and child cleanup.

The blocked-stdin test uses a one-second deadline and requires completion in
under two seconds against a five-second fixture. Its previous 250 ms budget
could expire during the two PHP process startups before the blocking fixture
started. The test still requires the fixture's PID and verifies that child is
reaped; the production deadline and cleanup behavior are unchanged.

The fake CLI publishes its PID readiness marker atomically after finishing
image metadata capture. Cancellation can otherwise stop that capture halfway
through and leave the cleanup test with an incomplete JSON receipt. Keep this
ordering when extending the fixture; the image cancellation case checks it.

## What is retained

The connector writes no prompt or answer files. It uses `--ephemeral`, disables
history, memories, analytics and telemetry exporters, and sets `RUST_LOG=off`.
It ignores user configuration and disables tools, plugins, hooks, skills,
browser access and agent delegation. It supplies only an allowlist of ordinary
process environment variables, excluding inherited API keys and endpoint
overrides. Unknown CLI versions and configuration fields fail closed.

Codex still creates authentication and metadata files, including SQLite files
and an installation ID. The synthetic probe checks those files for unique
request and answer markers and verifies that known conversation tables are
empty. That is evidence for the tested CLI, model and
configuration, not a promise that an arbitrary future version behaves alike.
Re-run it after binary, model or host configuration changes. A managed host's
system configuration is also part of that verification.

The model provider receives the conversation and supplied context. The probe
observes `store: false` in the API request; this is not a guarantee of zero
provider retention. Account policy, abuse monitoring, infrastructure logs,
backups and host crash dumps are separate concerns. Describe those limits
accurately in the application's privacy notice. Do not claim that no information
is stored anywhere.

Disable request-body logging and debug exception output in the application,
proxy and error reporting system. Keep visitor questions out of URLs and query
strings. The connector's own errors contain only a stable failure category.
Render output as text or safely escaped markup, and validate links against the
application's selected sources.

## Failure diagnostics

Pass `diagnosticReceiver: $receiver` to one `Codex` instance when a bounded
operator check needs more than the generic `FailureReason`. The receiver
implements `DiagnosticReceiver::receive(Diagnostic $diagnostic): void`.
It receives at most one notification per failed `complete()` call, after child
process and image cleanup. A successful call produces no notification. A
receiver exception is discarded; it cannot replace the original failure.
The connector keeps no diagnostic history and writes no diagnostic files.
The caller owns the receiver's lifetime and any permitted retention.

`Diagnostic` contains only `failureClass` and nullable `providerHttpStatus`.
Use `failureClass->value` for its fixed string value:

| Value | Evidence |
| --- | --- |
| `authentication` | An exact CLI token-refresh failure message, or reported HTTP 401 |
| `permission_denied` | Reported HTTP 403 |
| `rate_limit` | Reported HTTP 429 |
| `provider_request` | Another reported HTTP 4xx failure |
| `provider_service` | Reported HTTP 5xx failure |
| `model_catalog` | The trusted catalog no longer accepts the configured selection |
| `cli_version` | The executable reports an unsupported version |
| `timeout` | The connector's deadline expired |
| `cancelled` | The caller requested cancellation |
| `invalid_response` | The connector rejected output or its size |
| `unknown` | No supported classification is available |

The supported CLI JSON events contain a message, not a separate HTTP status
field. Classification accepts only full known token-refresh sentences and the
CLI's leading `unexpected status` or `exceeded retry limit, last status` formats.
It does not search arbitrary text for status numbers or infer a status from
authentication wording. For example, CLI 0.167.0 can turn a provider's HTTP 400
into a statusless error; that remains `unknown` with a `null` status. These are
reported error categories, not proof of an account's current state or permission
to refresh credentials, retry, change account or change model.

The receiver never receives provider text, stderr, prompts, answers, URLs,
request IDs or credentials. Do not expose the receiver through a public route,
query option or visitor-selected header. Omitting it preserves the generic
error path and skips message classification. No environment switch or global
receiver exists.

Run the diagnostic matrix against a local synthetic provider with:

```sh
python3 -B tests/wire_probe.py --binary /opt/codex/0.159.3/codex --model gpt-6-luna --diagnostics
```

This checks success and HTTP 400, 401, 403, 429 and 503, the fixed decoded
metadata and the existing content-retention checks. It uses no provider account.
The subprocess tests also cover statusless authentication, unknown or embedded
text, receiver isolation, callback failure, cancellation and timeouts. Their
deadlines allow both CLI startup and the version check before the tested event.

## Live search verification

Choose the CLI and model together. Keep the old executable available for
existing callers. Installing a newer binary alone never upgrades the model.

| CLI | Model with `medium` reasoning | Planning and evaluation | Search |
| --- | --- | --- | --- |
| 0.177.4 | `gpt-6.3-astra` | Require `resources/search-model-0.177.4.json` | Default tier |
| 0.159.3 | `gpt-6-astra` | Opt in with `resources/search-model-0.159.3.json` | Default tier |

`Codex::complete` supports default and Fast for both planning selections.
For 6.3, set the absolute installed catalog path. A missing, changed or
substituted catalog fails with `model_catalog` at completion. Unsupported
CLI pairings fail with `cli_version` before the CLI receives the request.
Invalid options can also fail at construction. Keep the executable and
catalog under administrator control. The version check cannot authenticate
an executable. Check its digest against your verified distribution.

For `WebSearch`, leave `modelCatalogPath` and `serviceTier` unset.
Its fixed public model catalog suppresses model-defined
execution, agent, patch and optional tools. Other profile settings remain
disabled. It does not read an account catalog, select another model or
change credentials. The account must already be approved for the application.

Run the probes on the selected pair. The probe creates an empty private
fixture home, checks the real CLI version and verifies the strict output
schema on every model request. For 6.3 run the following checks.

```sh
python3 -B tests/wire_probe.py --binary /opt/codex/0.177.4/codex --model gpt-6.3-astra --reasoning-effort medium --model-catalog resources/search-model-0.177.4.json --concurrency 3
python3 -B tests/wire_probe.py --binary /opt/codex/0.177.4/codex --model gpt-6.3-astra --reasoning-effort medium --model-catalog resources/search-model-0.177.4.json --service-tier fast --concurrency 3
python3 -B tests/wire_probe.py --binary /opt/codex/0.177.4/codex --model gpt-6.3-astra --reasoning-effort medium --web-search --search-event open-reference --concurrency 3
for event in completed empty absent failed missing-results hosted-completed hosted-failed open-url find-reference find-url reference-only navigation-failed navigation-missing-results
do
    python3 -B tests/wire_probe.py --binary /opt/codex/0.177.4/codex --model gpt-6.3-astra --reasoning-effort medium --web-search --search-event "$event" || exit 1
done
```

The previous pair keeps its own search checks.

```sh
python3 -B tests/wire_probe.py --binary /opt/codex/0.159.3/codex --model gpt-6-astra --reasoning-effort medium --web-search --concurrency 3
python3 -B tests/wire_probe.py --binary /opt/codex/0.159.3/codex --model gpt-6-astra --reasoning-effort medium --web-search --search-event absent
python3 -B tests/wire_probe.py --binary /opt/codex/0.159.3/codex --model gpt-6-astra --reasoning-effort medium --web-search --search-event failed
python3 -B tests/wire_probe.py --binary /opt/codex/0.159.3/codex --model gpt-6-astra --reasoning-effort medium --web-search --search-event missing-results
python3 -B tests/wire_probe.py --binary /opt/codex/0.159.3/codex --model gpt-6-astra --reasoning-effort medium --web-search --search-event hosted-failed
python3 -B tests/wire_probe.py --binary /opt/codex/0.159.3/codex --model gpt-6-astra --reasoning-effort medium --web-search --search-event open-reference --concurrency 3
python3 -B tests/wire_probe.py --binary /opt/codex/0.159.3/codex --model gpt-6-astra --reasoning-effort medium --web-search --search-event find-reference
python3 -B tests/wire_probe.py --binary /opt/codex/0.159.3/codex --model gpt-6-astra --reasoning-effort medium --web-search --search-event reference-only
python3 -B tests/wire_probe.py --binary /opt/codex/0.159.3/codex --model gpt-6-astra --reasoning-effort medium --web-search --search-event navigation-failed
python3 -B tests/wire_probe.py --binary /opt/codex/0.159.3/codex --model gpt-6-astra --reasoning-effort medium --web-search --search-event navigation-missing-results
```

The fixture makes the real CLI call a loopback search endpoint. It checks
`external_web_access=true`, only `web.run` in every tool declaration, the
backend completion receipt and a matching final JSON object. The missing,
failed and receipt-free cases must be rejected even if the model returns an
answer afterward. An `empty` case proves that zero hits still represent an
executed search. A `hosted-completed` event without the standalone receipt
also fails. Both tool declaration locations must be checked: top-level
`tools` and Responses Lite `input[type=additional_tools].tools`.

The CLI's [action mapping](https://github.com/openai/codex/blob/01fc69f4026735edfdf6789820549727a4867b11/codex-rs/ext/web-search/src/tool.rs)
describes opening a result reference as `other`, while a literal URL
becomes `open_page`. A find operation on a reference has `find_in_page` with
no URL. The adapter accepts their completed backend receipts without adding
to the search count. It still requires a separately completed search and
rejects missing receipts, unfinished calls and unknown action types.
`open-url` and `find-url` provide the corresponding literal-URL controls.
Repeat these sequences when changing the supported CLI; action details can
omit navigation references even when the backend request completes.

The probe reports `responses_fixture_http_status` separately from
`search_fixture_http_statuses`, which lists distinct search statuses without
preserving request order. A successful model response can follow a
failed search endpoint. CLI 0.159.3 does not expose that search HTTP status
through its supported completion events. Without a completed receipt, the
adapter reports `InvalidResponse`; the optional diagnostic has no provider
HTTP status. It must not infer 503 from an otherwise successful model response.
Run `failed` and `navigation-failed` with `--diagnostics` when changing this
path. The CLI-event decoder has no provider diagnostic for a missing receipt;
the public connector classifies that local rejection as `invalid_response`.

The fixture's matching product and answer markers check transport isolation.
They do not validate the caller's schema or prove that a recommendation follows
from a source. The adapter accepts a final JSON object; the application must
validate its fields and source claims even when `completedSearches` is positive.

For a tool-free planning call, opt that application's normal `Codex` instance
into the same protected package catalog through `Options::$modelCatalogPath`.
The normal profile retains `web_search=disabled`. Verify the exact combination:

```sh
python3 -B tests/wire_probe.py --binary /opt/codex/0.159.3/codex --model gpt-6-astra --reasoning-effort medium --model-catalog resources/search-model-0.159.3.json --concurrency 3
python3 -B tests/wire_probe.py --binary /opt/codex/0.159.3/codex --model gpt-6-astra --reasoning-effort medium --model-catalog resources/search-model-0.159.3.json --service-tier fast --concurrency 3
```

Both modes must expose zero tools, including in `additional_tools`. Ordinary
feature flags alone do not establish that boundary when model metadata
selects execution or agent capabilities. This explicit catalog selection is
local to the caller; installing the package changes no existing selection.

These tests use synthetic data, no service credentials and no external
provider. They establish the CLI contract, not account entitlement or useful
search results. The deployment owner runs one authorized synthetic live
search through the application's actual PHP process and verifies the final
answer and a positive `completedSearches` count. Its prompt must contain only
approved anonymous criteria. Do not log raw search output, queries, event
streams, provider errors or exception traces.

The 0.159.3 hosted search event drops the upstream success/failure status.
It is insufficient evidence on its own. Standalone search emits its completion
with `results` only after a successful endpoint response. The adapter requires
that structured receipt and rejects unfinished calls. This is an execution
check; the application still checks source claims, URLs and suitability.

## Release checks

Run `composer check` for every package release. After a profile, CLI, model,
or host change, run the synthetic wire probe on the target binary and model.
For an authorized application acceptance check, run one clearly synthetic
completion using its service account. Confirm a valid answer, cancellation behavior, bounded errors,
no conversation logging and the application's concurrency limits.

The initial local verification used Codex 0.159.2 with `gpt-6.1-sol` and
`gpt-6-luna`. Both synthetic wire probes had empty top-level tool lists and retained no content
markers. One real `gpt-6.1-sol` completion through the PHP connector returned the
expected JSON answer in 6.68 seconds. This is a smoke test, not a latency target.
On 2026-10-01, the deployment owner also ran the probe on Linux with the direct
Codex 0.159.3 executable, `gpt-6-luna` and three concurrent requests under an
isolated service account. Both successful responses and provider errors passed.
There were no top-level tool declarations, retained content markers or conversation-table
rows, and response storage was disabled. The tested source and probe files
matched the `v0.1.0` release. This check used a local synthetic provider; it is
separate from the authenticated application check on that host.
Neither historical matrix checked nested `additional_tools`.

Relevant upstream references are [non-interactive mode](https://learn.chatgpt.com/docs/non-interactive-mode)
and the [configuration reference](https://learn.chatgpt.com/docs/config-file/config-reference).
The installed CLI's help and the wire probe establish what the deployed binary
actually supports.
