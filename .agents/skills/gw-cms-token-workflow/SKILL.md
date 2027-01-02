---
name: gw-cms-token-workflow
description: Save tokens on GW-CMS work by using compact rg, workflow-map.php, targeted line reads, optional Graphify for multi-hop tracing, loading skills only when needed, and keeping replies short. Use for codebase questions, audits, implementation, and any request to reduce token use.
---

# GW-CMS token workflow

Use this order. Stop as soon as the question is answered.

## 1. Look up, do not browse

Default to scoped compact `rg` (prints `file:line` only, ~70% less output than full-line `rg`, ~40 ms, never stale, catches `app(...)` calls):

```powershell
rg --no-config --color never --no-heading --path-separator / -nH --only-matching --replace '' -g '*.php' -e '(?:->|::)methodName\s*\(' app routes tests
```

Use the workflow map for routes and roles:

```powershell
php tools/workflow-map.php lto-renewal sales_support
```

Search an exact screen label when the task starts from the UI.

Then open only the cited line ranges, not whole files.

### Optional: Graphify (multi-hop or high-fan-in PHP symbols only)

Use Graphify only when tracing multi-hop call chains (`depth >= 2`) or high-fan-in PHP symbols (20+ callers):

```powershell
$graphify = '.\storage\app\private\codex-tools\graphify\bin\graphify.exe'
$env:GRAPHIFY_BACKEND = 'none'
$env:GRAPHIFY_QUERY_LOG_DISABLE = '1'
$env:PYTHONUTF8 = '1'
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

Confirm Laravel `app(...)` calls with a scoped `rg` search, because Graphify misses those. Refresh a stale graph with `& $graphify update .`. Do not run `graphify extract` with a model backend unless the user asks.

## 2. Keep large files out of context

- Do not read `graphify-out/graph.json`, `graph.html`, or `GRAPH_REPORT.md` into the chat.
- Do not load the full Graphify skill for an ordinary lookup. Invoke `/graphify` only to build, refresh, or query the graph by name.
- Do not load Caveman helper skills unless the user names them. The always-on reply rules already live in the user `AGENTS.md`.
- Load an `addyosmani/agent-skills` workflow only when the current task matches that skill. Do not load `using-agent-skills` unless routing is unclear.
- Read a spec, controller, or test by the needed section, not the whole file, unless the task requires the whole file.

## 3. Run verification quietly on pass

Use native quiet flags for focused checks (fewer tokens, ~300 ms faster, keeps Pint failure JSON):

```powershell
php artisan test --compact --no-ansi path/to/Test.php
php vendor/bin/pint --test path/to/File.php
node --test --test-reporter=dot path/to/file.test.mjs
npx.cmd vite build --logLevel warn
```

Use `tools/quiet-run.ps1` for large suites (50+ tests, where dot output grows) or exit-code-only checks (prints 1 summary line on pass, full raw output and original exit code on failure):

```powershell
powershell -NoProfile -File .\tools\quiet-run.ps1 test
powershell -NoProfile -File .\tools\quiet-run.ps1 js
powershell -NoProfile -File .\tools\quiet-run.ps1 pint
powershell -NoProfile -File .\tools\quiet-run.ps1 build
```

## 4. Reply short

Keep every technical fact, path, command, and error string exact. Drop greetings, recaps, and restated plans. Say `normal mode` when a full audit or design write-up needs ordinary prose.

## 5. Verify in source

A graph hit is a lead. Check the cited source and the focused test before treating it as fact.
