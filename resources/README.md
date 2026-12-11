# Search model definition

`search-model-0.159.3.json` contains the public `gpt-6-astra` definition from
[Codex 0.159.3](https://github.com/openai/codex/blob/01fc69f4026735edfdf6789820549727a4867b11/codex-rs/models-manager/models.json).
The upstream instruction template is preserved. The following capability
fields are restricted for the separate search call:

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
The file is protected by a fixed digest before each search. There is no
runtime catalog download or fallback. Updating it requires a package change
and the same transport checks.

The adapted catalog retains the upstream Apache 2.0 license in
[CODEX-LICENSE](CODEX-LICENSE). The package's own PHP code remains MIT.
