# Changelog

## 0.4.1 - 2026-12-14

Adds `gpt-6.3-astra` with medium reasoning on Codex CLI 0.177.4. Select
the two together. For planning and evaluation with `Codex::complete`, set
`modelCatalogPath` to the installed `resources/search-model-0.177.4.json`
and use the default tier or Fast. For `WebSearch::search`, omit the catalog
and tier. The connector checks the packaged definition on each 6.3 call.

The original `gpt-6-astra` search profile stays on CLI 0.159.3. Other
existing CLI selections and public signatures are unchanged. There is no
automatic model selection, version fallback or change to account access.
The wire probe now checks the profile's CLI version and strict output
schema as well as both tool lists and the search receipts.

## 0.4.0 - 2026-12-11

Adds the separate `WebSearch::search` call with a fixed CLI 0.159.3 / Astra
Medium profile, a packaged public model definition and only `web.run`.
It returns JSON text and the number of completed searches with structured
backend receipts. Missing, incomplete or failed searches cannot be replaced
by model-written citations. Existing `Codex::complete` calls retain their
search-disabled profile, public signature and process limits.

The synthetic wire check now inspects Responses Lite `additional_tools` as
well as top-level tool declarations and exercises the actual standalone
search endpoint. It verifies live access, tool scope, search receipts,
concurrent isolation and content retention without using an account.
Application owners verify their installed binary and approved service access.

Ordinary `Codex` callers may explicitly select the packaged model catalog for
tool-free Astra/Medium planning. This leaves search disabled. Documentation
now distinguishes disabling flags from the effective tool declarations and
qualifies historical checks that inspected only the top-level list.

Independent review caught reference-based navigation being rejected after a
successful search. The decoder now accepts completed open and find receipts
for both references and URLs without counting navigation as another search.
The wire probe exercises that sequence and separately reports model-endpoint
and search-endpoint statuses. Schema and source validation remain with callers.
With diagnostics enabled, the probe also checks the nullable diagnostic fields
of a rejected search receipt, including failure after an earlier valid search.

Upgrade by selecting the new API or catalog explicitly. Installing 0.4.0
does not change existing callers' model, tier or effective tool selection.
Search supports only CLI 0.159.3, Astra/Medium and the default tier. The
packaged planning catalog was checked on that CLI with default and Fast tiers.
Local PHP tests, synthetic wire checks on macOS and Linux, and independent
review cover these paths. They do not establish real provider access or the
correctness of an application's recommendations.

## 0.3.1 - 2026-11-23

Adds an optional `DiagnosticReceiver` to an individual `Codex` instance.
Failed calls can report a fixed `DiagnosticClass` and an HTTP status when the
CLI actually reports one. Unknown failures and absent statuses stay unknown.
The receiver gets no provider text or request content. Default calls keep the
same generic `Failure`, process cleanup, profile, model and tier behavior.

The same receiver contract is available in 0.2.5 for applications on the 0.2
line. This release retains the optional JPEG support introduced in 0.3.0.
Subprocess tests cover privacy, isolation and cleanup; the synthetic wire probe
adds a diagnostic matrix without account access or paid model calls.

## 0.3.0 — 2026-11-17

`Codex::complete` accepts an optional named `image` argument containing a
`JpegImage`. Existing text calls and their cancellation argument are unchanged.
The adapter accepts one decodable JPEG up to 4 MiB, 4096 pixels per side and
4,194,304 pixels total. GD is required only for image validation. The shared
Stage Chat request and connector contracts remain unchanged.

The CLI receives the image through a private temporary file and treats it as
untrusted input. Tool-disabling flags remain unchanged. The file is removed after completion,
provider failure, malformed output, cancellation or timeout. Unexpected process
death can bypass cleanup; applications own recovery and provider authorization.
Original image bytes, including metadata, are sent unchanged.

Local checks cover validation, permissions, exact image bytes, cleanup and
unchanged text behavior. The wire probe adds `--image` to verify image isolation,
empty top-level tool lists, disabled response storage and absence of retained content
against a local synthetic provider. No account credentials or real provider
calls are used for these checks.
The historical probe did not inspect nested `additional_tools`; these results
do not establish that every effective tool list was empty.

## 0.2.4 — 2026-11-13

Codex CLI 0.167.0 joins the existing verified version allowlist. The connector
keeps the same API, model selection, reasoning and speed defaults, execution
profile, authentication boundary, process limits and failure categories.
Other unverified versions still fail before receiving conversation data.

The synthetic wire probe now decodes actual CLI output through the connector's
event decoder. Default and Fast requests passed success and rejection at three
concurrent requests on macOS with CLI 0.167.0, Luna/Low and PHP 8.4.27, with
empty top-level tool lists, no provider response storage and no retained conversation markers. No real
provider completion or account change was part of this compatibility check.
Nested `additional_tools` was not inspected by this historical probe.

The blocked-stdin test now leaves time for both PHP process startups while
retaining a strict deadline and child-reaping checks. Documentation distinguishes
the process deadline from configuration work and operating-system cleanup.

## 0.2.3 — 2026-10-02

`Options::$modelCatalogPath` accepts a protected static CLI catalog file.
`serviceTier: 'ultrafast'` requires this explicit catalog to advertise the exact
selected model, reasoning effort and tier. Missing, malformed or unadvertised
metadata fails at configuration time. The connector rechecks before starting
any CLI process; a catalog that loses support returns `Unavailable`.

The profile passes the validated path through `model_catalog_json`. Defaults
and Fast without a catalog keep their previous behavior. Actual catalog
metadata advertised Astra Max with Ultrafast, and synthetic wire matrices
passed on CLI 0.160.0/macOS and 0.159.3/Linux for exact selection, success,
provider rejection, concurrency and the existing privacy profile.

Catalog metadata does not prove current authentication or provider acceptance.
The application owns its approved account, catalog provenance and deployment.
The package supplies no account catalog and does not modify credentials.

## 0.2.2 — 2026-10-02

`Options::$reasoningEffort` also accepts `max`. GPT-6 Astra sends Max independently
of the default or explicit Fast tier. Codex CLI 0.160.0 joins the supported
0.159.2 and 0.159.3 versions. Existing defaults and process limits are unchanged.

Ultrafast remains rejected locally in 0.2.2. The tested service-home catalog
snapshots on 0.159.3 and 0.160.0 advertised Fast but no Ultrafast tier;
the CLI silently omits an unadvertised tier. The connector does not replace catalog metadata or
substitute a different tier. Reasoning `ultra` remains rejected.

Those snapshots did not establish successful provider authentication or
Ultrafast availability for a different account.

The wire probe accepts an explicit reasoning effort and checks the exact
outbound value. Default and Fast probes with Sol/Low and Astra/Max verify
success, rejection, three concurrent processes and the existing privacy profile.

## 0.2.1 — 2026-10-01

Public Packagist installation replaces private VCS configuration. Operational
examples use generic service paths. Contribution, security, and release guides
describe local checks and public PRs for people and agents.

No connector API, execution profile, supported CLI, or retention behavior changes
from 0.2.0. The Stage Chat dependency remains compatible with 0.1.

## 0.2.0 — 2026-10-01

`Options::$serviceTier` accepts explicit `fast` or `null`. Fast enables the CLI
feature and requests the provider's `priority` tier independently of reasoning
effort. Invalid tiers fail locally; provider rejection never triggers a model
or tier fallback. Omitting the option preserves the previous profile.

Default and Fast wire probes verify success, rejection, exact model/tier,
empty top-level tool lists, disabled response storage, and three concurrent processes.
Nested `additional_tools` was not inspected by this historical probe.
Provider-confirmed served-tier metadata and latency guarantees are not exposed.

## 0.1.0 — 2026-10-01

Initial MIT Codex CLI implementation of Stage Chat. The adapter uses private
directories, stdin input, an ephemeral profile with tool-disabling flags, bounded output,
cancellation, child cleanup, and content-free failures. CLI versions 0.159.2
and 0.159.3 are supported. Applications own retrieval, policy, and rendering.
Initial wire checks inspected only top-level tools; they did not establish
that nested `additional_tools` was empty.
