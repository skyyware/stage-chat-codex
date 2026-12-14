# Search model definitions

`search-model-0.159.3.json` contains the public `gpt-6-astra` definition from
[Codex 0.159.3](https://github.com/openai/codex/blob/01fc69f4026735edfdf6789820549727a4867b11/codex-rs/models-manager/models.json).
`search-model-0.177.4.json` contains the public `gpt-6.3-astra` definition from
[Codex 0.177.4](https://github.com/openai/codex/blob/50c90d2e9294930c2a5ee77eb106498f1e2a096e/codex-rs/models-manager/models.json).
The source catalog's Git blob is `4a770ec93bc3850a64b7335cd47bcae47e129a5e`.
The original slug, minimum client version, supported reasoning levels and
instruction templates are preserved. Both catalogs restrict five fields.

- `tool_mode`: `direct`
- `multi_agent_version`: `disabled`
- `apply_patch_tool_type`: `null`
- `experimental_supported_tools`: `[]`
- `node_repl_disabled`: `true`

The package also disables the other tools through its fixed profile. The
real CLI wire probe checks both top-level tools and Responses Lite
`additional_tools` entries. It must observe only the `web.run` namespace
function, a live search endpoint request and a matching completion receipt.
Feature flags alone do not override this model's built-in tool metadata.

This is public software metadata, not an account catalog or an access grant.
The connector verifies the selected file's digest before each search and
before ordinary Astra 6.3 requests. There is no runtime catalog download or
fallback. Adding a model requires a public definition, its own pinned CLI and
the same transport checks. Renaming an existing definition is insufficient.

Both adapted catalogs retain the upstream Apache 2.0 license in
[CODEX-LICENSE](CODEX-LICENSE). The package's own PHP code remains MIT.
