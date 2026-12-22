---
name: gw-cms-token-workflow
description: Save tokens on GW-CMS work by using cheap Graphify lookups, loading skills only when needed, and keeping replies short. Use for codebase questions, audits, implementation, and any request to reduce token use.
---

# GW-CMS token workflow

Use this order. Stop as soon as the question is answered.

## 1. Look up, do not browse

Set the CLI once per shell:

```powershell
$graphify = '.\storage\app\private\codex-tools\graphify\bin\graphify.exe'
$env:GRAPHIFY_BACKEND = 'none'
$env:GRAPHIFY_QUERY_LOG_DISABLE = '1'
$env:PYTHONUTF8 = '1'
```

Prefer these terse commands. They read `graphify-out/graph.json` and print file and line only:

```powershell
& $graphify def Class.method
& $graphify callers Class.method
& $graphify callees Class.method
& $graphify tests Class.method
& $graphify outline path/to/File.php
```

For a known PHP symbol and its callers, the grouped helper is also fine:

```powershell
powershell -NoProfile -File .\tools\graphify-callers.ps1 'app/Services/Dnd/CompletedDealerDossier.php::.siteFileMeta()' -Depth 1
```

Then open only the cited lines. Confirm Laravel `app(...)` calls with a scoped `rg` search, because the graph misses some of those.

Use the workflow map for routes and roles:

```powershell
php tools/workflow-map.php lto-renewal sales_support
```

Search an exact screen label when the task starts from the UI.

Refresh a stale graph with `& $graphify update .`. Do not run `graphify extract` with a model backend unless the user asks.

## 2. Keep large files out of context

- Do not read `graphify-out/graph.json`, `graph.html`, or `GRAPH_REPORT.md` into the chat.
- Do not load the full Graphify skill for an ordinary lookup. Invoke `/graphify` only to build, refresh, or query the graph by name.
- Do not load Caveman helper skills unless the user names them. The always-on reply rules already live in the user `AGENTS.md`.
- Load an `addyosmani/agent-skills` workflow only when the current task matches that skill. Do not load `using-agent-skills` unless routing is unclear.
- Read a spec, controller, or test by the needed section, not the whole file, unless the task requires the whole file.

## 3. Reply short

Keep every technical fact, path, command, and error string exact. Drop greetings, recaps, and restated plans. Say `normal mode` when a full audit or design write-up needs ordinary prose.

## 4. Verify in source

A graph hit is a lead. Check the cited source and the focused test before treating it as fact.
