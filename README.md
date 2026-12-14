# Stage Chat Codex

Use the Codex CLI as a stateless chat provider from PHP. Each request returns
one JSON answer. There is no conversation database or shared agent session.
PHP 8.4 or newer, macOS or Linux, MIT licensed. The bundled public Codex model
definitions have their own [Apache 2.0 license and provenance](resources/README.md).

Choose one tested pair for live search and tool-free planning or evaluation.
Both use `reasoningEffort: 'medium'`. The connector never substitutes a model.

| Model | Codex CLI | Planning catalog under the installed package |
| --- | --- | --- |
| `gpt-6.3-astra` | `0.177.4` | `resources/search-model-0.177.4.json` |
| `gpt-6-astra` | `0.159.3` | `resources/search-model-0.159.3.json` |

CLI 0.177.4 is reserved for the first row. Other ordinary calls retain CLI
0.159.2, 0.159.3, 0.160.0 and 0.167.0. A mismatched CLI fails before receiving
conversation data. Run the wire probe on the deployed binary before serving requests.

## Install

Install the public package from
[Packagist](https://packagist.org/packages/skyyware/stage-chat-codex):

```sh
composer require skyyware/stage-chat-codex:^0.4.1
```

Composer also installs Stage Chat. No GitHub account, SSH identity, or VCS
override is required. Commit the application's lockfile. Version 0.4.1 adds
explicit Astra 6.3 support. Upgrading the package leaves model selection
with the application. Existing text and JPEG calls retain their API. Read
[the changelog](CHANGELOG.md) before updating. Running real completions requires
a separately installed, supported Codex CLI and an approved authenticated account.

## Use

Prepare the private directories and authenticate the service account as
described in [operations](docs/operations.md). The output schema is a static,
trusted application file. It must describe a JSON object.

```php
use Stage\Chat\Codex\Codex;
use Stage\Chat\Codex\Options;
use Stage\Chat\Message;
use Stage\Chat\Request;
use Stage\Chat\Role;

$chat = new Codex(new Options(
    binary: '/opt/codex/0.177.4/codex',
    workingDirectory: '/srv/stage-chat/work',
    codexHome: '/srv/stage-chat/codex',
    model: 'gpt-6.3-astra',
    outputSchema: '/srv/stage-chat/schema/answer.json',
    timeoutSeconds: 25,
    reasoningEffort: 'medium',
    serviceTier: 'fast',
    modelCatalogPath: '/srv/stage-chat/vendor/skyyware/stage-chat-codex/resources/search-model-0.177.4.json',
));

$response = $chat->complete(new Request(
    instructions: 'Answer from the context. Return JSON matching the answer schema.',
    context: 'The library opens at 09:00.',
    messages: [new Message(Role::User, 'When does the library open?')],
));

$answer = json_decode($response->text, true, 32, JSON_THROW_ON_ERROR);
```

`serviceTier: 'fast'` explicitly requests Fast Mode. The connector enables the
CLI's Fast feature and selects its `fast` tier, which sends `priority` to the
provider. Reasoning effort is independent. Omit `serviceTier` or use `null` to
keep the existing CLI default. Ultrafast also requires an explicit catalog;
other tier strings are rejected. The connector
does not switch models or retry with a different tier. Fast Mode requires
account and model support and consumes more usage; see
[availability and verification](docs/operations.md#fast-mode).

For ordinary GPT-6 Astra calls outside the two profiles above, you can also
select `model: 'gpt-6-astra', reasoningEffort: 'max'` with suitable metadata.
Max works independently of the default or Fast tier. The default reasoning
remains `low`; verify the selected model's support with the wire probe.
For Ultrafast, select `serviceTier: 'ultrafast'` and
`modelCatalogPath: '/srv/stage-chat/models.json'`. The application supplies
a protected, static catalog obtained from its approved account. A catalog
lists models and their advertised reasoning levels and speed tiers. It
must advertise the exact model, reasoning effort and tier. Invalid or missing
metadata fails before the CLI starts. A catalog check proves advertised
capabilities; account access still requires a successful provider call.
See [reasoning and Ultrafast limits](docs/operations.md#reasoning-and-ultrafast).

For tool-free planning and evaluation, set `modelCatalogPath` to the absolute
path of the installed file in the matching row. Astra 6.3 requires this file
and checks its digest on every call. Missing or substituted files fail closed.
For the original Astra model the packaged planning catalog remains opt-in.
These calls retain `web_search=disabled`. The fixed catalogs remove
model-defined execution and agent capabilities.
Default and Fast tiers have a [dedicated wire check](docs/operations.md#live-search-verification).
Disabling feature flags alone does not establish a tool-free request for every
model catalog. Installing the package changes no existing caller's selection.

For that example, `answer.json` can contain:

```json
{
  "type": "object",
  "properties": {"answer": {"type": "string"}},
  "required": ["answer"],
  "additionalProperties": false
}
```

Keep instructions, model, schema and process configuration under application
control. Pass retrieved text and browser history only through `context` and
`messages`. The connector sends that data through stdin, never command arguments
or request files. It validates the CLI protocol and that the final answer is a
JSON object. The application must validate its answer schema, facts, source IDs
and links before rendering. A provider's schema constraint does not replace
those checks.

The optional cancellation closure returns `true` to stop a request. Catch
`Stage\Chat\Failure` and inspect `$failure->reason` for `Unavailable`, `Timeout`,
`Cancelled` or `InvalidResponse`. Messages contain no provider payload. Never
log request objects, raw subprocess output or exception traces.

The process deadline covers startup, the CLI version check and completion.
Configuration and catalog validation happen before that deadline. Cancellation callbacks must
return promptly. Cleanup sends SIGTERM to the direct child, waits up to 200 ms,
then sends SIGKILL if needed and reaps it. This is not a hard real-time or
process-tree termination guarantee. Allow cleanup time in the caller's deadline.
Output and stderr together are limited to 256 KiB by default. The connector starts no shell,
exposes no configurable tools, discards stderr and terminates the child on
cancellation, timeout or malformed output. It returns a final answer rather
than streaming partial text.

Authentication, retrieval, tenant isolation, safe HTML rendering, request and
concurrency limits, browser history and the maximum number of answer points
belong in the application. Stage core and Stage CMS are not runtime dependencies.

## Separate live web search

`WebSearch::search` makes a separate search request using either pair above.
Set `medium` reasoning and leave both `serviceTier` and `modelCatalogPath`
unset. Search uses the default tier and selects the matching packaged
definition internally. It rejects catalog overrides and accepts text only.

```php
use Stage\Chat\Codex\WebSearch;

$search = new WebSearch(new Options(
    binary: '/opt/codex/0.177.4/codex',
    workingDirectory: '/srv/stage-chat/search-work',
    codexHome: '/srv/stage-chat/codex',
    model: 'gpt-6.3-astra',
    outputSchema: '/srv/stage-chat/schema/search.json',
    reasoningEffort: 'medium',
));

$result = $search->search(new Request(
    instructions: 'Find current public product information. Return JSON matching the search schema.',
    context: 'A waterproof backpack available in Germany for at most EUR 60.',
    messages: [new Message(Role::User, 'Find suitable options and cite their public pages.')],
));

$answer = json_decode($result->text, true, 32, JSON_THROW_ON_ERROR);
$executedSearches = $result->completedSearches;
```

Use a new request containing only the criteria approved for external search.
Do not pass a private chat transcript, names or unrelated retrieved context.
The schema remains a static application file. The application validates the
answer, links, product suitability and current prices before displaying them.

Only the standalone `web.run` tool is offered. A successful return requires
at least one completed search with a structured backend receipt. Empty results
still count as an executed search. A model's claim, a list of links in its
answer, a hosted search event without results, or an unfinished search does
not count. Opening a page alone does not satisfy this requirement.
`completedSearches` proves execution, not the accuracy or freshness of every
statement in the answer. Missing evidence returns `InvalidResponse`.
Following a result by URL or reference preserves that search count. Navigation
never counts as another search. The CLI represents a reference-based open as
`other`; its structured completion is accepted only as a non-search receipt.

Cancellation, process and output limits, content-free failures and optional
`DiagnosticReceiver` are shared with `Codex`. Existing `Codex::complete` calls
keep their API and search-disabled profile. See
[search verification](docs/operations.md#live-search-verification).

## Inspect one failure

Versions 0.3.1 and 0.2.5 add an optional receiver to an individual `Codex`
instance. Bind it only for the operation you need to diagnose:

```php
use Stage\Chat\Codex\Diagnostic;
use Stage\Chat\Codex\DiagnosticReceiver;

$receiver = new class implements DiagnosticReceiver {
    public ?Diagnostic $failure = null;

    public function receive(Diagnostic $diagnostic): void
    {
        $this->failure = $diagnostic;
    }
};
$connector = new Codex($options, diagnosticReceiver: $receiver);
```

`complete()` still throws the same `Stage\Chat\Failure`. After a failed call,
the receiver has at most one `Diagnostic` with two readonly fields:
`failureClass`, a `DiagnosticClass` enum, and `providerHttpStatus`, an integer
or `null`. Successful calls do not notify it. Receiver exceptions are discarded
after process cleanup, preserving the original failure.

Known CLI authentication messages and reported HTTP failures map to fixed
categories. Unrecognized failures remain `unknown`; a missing HTTP status stays
`null`. A generic process failure does not prove an authentication problem.
The receiver gets no message, URL, request ID, output, stderr or credentials.
Stderr remains discarded. Without a receiver, diagnostic parsing is disabled.
See [diagnostic limits](docs/operations.md#failure-diagnostics) before using the
result. Keep this operator-only choice out of visitor-controlled requests.

## Attach a JPEG

The Codex adapter accepts one optional JPEG alongside the request:

```php
use Stage\Chat\Codex\JpegImage;

$response = $chat->complete($request, image: new JpegImage($jpegBytes));
```

`$jpegBytes` contains the JPEG itself, not a path or URL. The image must be at
most 4 MiB, at most 4096 pixels on either side, and at most 4,194,304 pixels in
total. GD is required for image validation; text-only callers do not need it.
Invalid or undecodable images throw `InvalidArgumentException` before any
process starts. The existing second `cancelled` argument keeps its meaning.
Image input is specific to this adapter; the shared `Stage\Chat\Request` and
`Connector` interface remain unchanged.

For frame selection, build a small contact sheet in the application and request
a frame number using its static output schema. Verify the returned number
against the supplied frames before using it. The connector does not extract
frames, select a thumbnail itself, or validate the meaning of a model answer.

The image reaches the provider as user data. Text inside it grants no tool
permissions. The same selected model catalog, disabling flags, tier, deadline
and output limits apply; verify the effective tools for that combination.
A private temporary file exists during completion and is removed
on return, provider failure, cancellation or timeout. Configure a suitable
private runtime temp location; see [image lifecycle](docs/operations.md#image-lifecycle).
Bytes are sent unchanged, including metadata: strip metadata in the application
when it is unnecessary. Image-capable model and account access require separate
verification with an authorized synthetic input.

## Verify

```sh
composer install
composer check
python3 -B tests/wire_probe.py --binary /opt/codex/0.177.4/codex --model gpt-6.3-astra --reasoning-effort medium --model-catalog resources/search-model-0.177.4.json --concurrency 3
python3 -B tests/wire_probe.py --binary /opt/codex/0.177.4/codex --model gpt-6.3-astra --reasoning-effort medium --model-catalog resources/search-model-0.177.4.json --service-tier fast --concurrency 3
python3 -B tests/wire_probe.py --binary /opt/codex/0.177.4/codex --model gpt-6.3-astra --reasoning-effort medium --web-search --search-event open-reference --concurrency 3
```

These commands exercise the fixed Astra 6.3 profile. For another
deployed selection, supply that exact model, reasoning and trusted catalog;
add `--image` for JPEG input. Sol or Astra without a restrictive catalog can
fail with `Tools enabled in the standard profile` on CLI 0.159.3. That is a
real boundary failure; do not remove the assertion or treat it as a passing
example. Verify Ultrafast only with a catalog that advertises it.

`composer check` exercises real subprocess pipes with a local fake CLI,
including cancellation, blocked stdin, timeouts, malformed and oversized
responses, child cleanup and unknown CLI versions. PHPStan runs at its maximum
level. The tests need PHP's POSIX extension.

The Python probe runs the actual CLI against a local synthetic server. It needs
no account or model call. It verifies the exact model, service tier and reasoning
effort, the CLI version and the strict response schema. It decodes the
actual CLI output with the connector's event decoder.
It also checks both tool lists: no tools for ordinary planning, or only
`web.run` for separate search. It checks that response storage is disabled,
personal configuration is ignored, context stays in the user data,
the JSON answer arrives and no prompt or answer marker appears in the temporary
CLI home. It checks successful and failed provider responses, known conversation
tables and isolation between concurrent requests. CLI metadata files are expected.
With `--image`, it also checks that each synthetic JPEG reaches its own request
byte-for-byte as untrusted image data and leaves no image content in the CLI home.
See the privacy limits in
[operations](docs/operations.md).

Contributions from people and agents are welcome. Read
[CONTRIBUTING.md](CONTRIBUTING.md), [AGENTS.md](AGENTS.md), and
[RELEASING.md](RELEASING.md). Use [private reporting](SECURITY.md) for vulnerabilities.
