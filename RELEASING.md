# Release Stage Chat Codex

Follow the [Stage package release workflow](https://github.com/skyyware/stage/blob/main/docs/releases.md).
This repository owns `skyyware/stage-chat-codex` and its fixed CLI adapter.

Review package docs, executable examples, and affected stage.dev curated
articles in the same delivery. Follow the shared
[documentation and Starchat knowledge review](https://github.com/skyyware/stage/blob/main/docs/releases.md#review-documentation-and-starchat-knowledge)
for source mappings, installation ownership, and verification.

Run `composer check`. A profile, model, or supported CLI change also needs
the documented default and Fast wire probes on the target binary and host,
with success, rejection, and concurrency checks. Image changes need the same
matrix with `--image`, plus private-file cleanup checks through `Codex::complete`.
The separate `WebSearch` profile supports only the default tier. Run its
documented success and receipt-rejection cases on both supported pairs.
Verify optional tool-free planning with the packaged catalog in both default
and Fast tiers. Inspect both tool-declaration locations; historical checks
of only the top-level list are insufficient for this boundary.
Added reasoning levels need
the same probe matrix with their advertised model. A documentation-only release
does not need another paid provider batch.

Install the exact public version in a fresh Composer consumer without
authentication or VCS overrides. Exercise `Codex::complete` through real
subprocess pipes with the local fake CLI, including explicit Fast and
catalog-backed Ultrafast selection and rejection without an advertised tier.
For JPEG releases, execute the documented image call and verify its temporary
file is removed. Keep a text-only call working without GD.
Verify both this package's reference and the resolved Stage Chat reference.

The current release is 0.4.1. Ordinary calls retain CLI versions 0.159.2,
0.159.3, 0.160.0 and 0.167.0. CLI 0.177.4 is reserved for `gpt-6.3-astra`
with medium reasoning. Verify that pair and the existing `gpt-6-astra`
with CLI 0.159.3 and medium reasoning. Reject crossed pairs before sending
input. Check the packaged catalog against its pinned upstream definition
and the five restrictions in [resources](resources/README.md).
Search uses only the default tier. Planning also supports Fast. This release
retains the opt-in diagnostic receiver and bounded JPEG input with GD
validation and private temporary files. Run the diagnostic wire matrix with
`--diagnostics` when changing failure classification or receipt rejection.
The 0.2.5 patch provides the same receiver without adding image input.
Existing text calls, disabling flags and the trusted catalog
requirement for Ultrafast remain unchanged. Use genuine catalog metadata for the wire check
and keep that account-specific runtime configuration out of the public package. Later releases
must update the changelog, examples, CLI compatibility, and verification limits
before publication.
