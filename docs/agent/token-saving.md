# Token-saving workflow

GW-CMS already keeps a local Graphify index. Use that index, load skills only when they apply, and keep replies short.

## What each piece does

| Piece | Saves | Cost if misused |
| --- | --- | --- |
| Graphify `def`, `callers`, `tests`, `outline` | Input tokens, by returning file and line instead of file contents | A stale graph misses new calls |
| Agent skills | Input tokens, because a skill body loads only when the task needs it | A broad skill description can load a large skill on every coding question |
| Caveman reply rules | Output tokens, by cutting filler | Always-on rules add a small input cost every session |

## Daily use

1. Start a new chat after installing or changing skills.
2. Ask the coding question directly. The agent should look up symbols with Graphify, then open only the cited source and tests.
3. Say `/graphify` only when you want the graph built, refreshed, or queried by name.
4. Say `normal mode` when you want a full report. Say `caveman mode` to turn the short replies back on.

## Commands

```powershell
$graphify = '.\storage\app\private\codex-tools\graphify\bin\graphify.exe'
$env:GRAPHIFY_BACKEND = 'none'
$env:GRAPHIFY_QUERY_LOG_DISABLE = '1'
& $graphify callers DealerDevelopmentPersistence.resolveFileId
& $graphify update .
```

PowerShell 7 is optional. Windows PowerShell can run `tools/graphify-callers.ps1`.

## Installed locations

- Graphify CLI: `storage/app/private/codex-tools/graphify/bin/graphify.exe` (already present, version 0.9.130)
- Graph: `graphify-out/` (gitignored)
- Graphify skill: `.agents/skills/graphify/` in this repo, plus the user copies under `~/.agents/skills` and `~/.codex/skills`
- Workflow skill: `.agents/skills/gw-cms-token-workflow/`
- Engineering workflow skills: `.agents/skills/` from `addyosmani/agent-skills`, tracked in `skills-lock.json`
- Caveman skills: `~/.agents/skills` and `~/.grok/skills`
- Caveman always-on rules: `~/.grok/AGENTS.md`

Restore the engineering skills with `npx skills install`. Update them with `npx skills update -p`. Start a new chat after installing or changing skills.

Uninstall Caveman with `npx -y github:JuliusBrussee/caveman -- --uninstall`.
