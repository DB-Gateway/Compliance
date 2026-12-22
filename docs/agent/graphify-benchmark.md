# Graphify benchmark

Measured on the GW-CMS Windows working tree at `61a63db` on December 23, 2026, with Graphify 0.9.130, PowerShell 7.7.0, and ripgrep 15.2.0. A local code-only refresh with `GRAPHIFY_BACKEND=none` produced 4,024 nodes and 9,085 edges.

## Direct caller lookup

Graphify's grouped output found every source-verified call site for five of seven methods. On those five, it used **56% less output than compact `rg`** and **87% less than full-line `rg`**. The median lookup took **1.57 s** with the grouped helper and **41 ms** with compact `rg`. Two Laravel service lookups accounted for all 24 missed call sites.

| PHP method | Graphify / source call sites | Raw Graphify bytes | Grouped Graphify bytes | Full-line `rg` bytes | Compact `rg` bytes | Grouped / compact latency |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| `CompletedDealerDossier::siteFileMeta` | 29 / 29 | 847 | 353 | 5,099 | 1,425 | 1,583 / 43 ms |
| `GreenPrerequisiteEvaluator::evaluateLoadedDndHandoff` | 2 / 2 | 255 | 157 | 320 | 126 | 1,501 / 41 ms |
| `DocumentRenewalService::resolveCurrentFile` | 1 / 1 | 157 | 77 | 139 | 72 | 1,780 / 42 ms |
| `DealerDevelopmentPersistence::dispatchHistoryForDisplay` | 2 / 2 | 233 | 133 | 313 | 111 | 1,493 / 37 ms |
| `DealerDevelopmentPersistence::resolveCompany` | 3 / 3 | 334 | 118 | 505 | 188 | 1,567 / 38 ms |
| `LtoBusinessPermitDocuments::requirementsForSite` | 4 / 7 | 484 | 242 | 1,139 | 439 | 1,614 / 41 ms |
| `AuditLogger::record` | 14 / 35 | 1,229 | 689 | 3,981 | 2,080 | 1,561 / 39 ms |
| **Total for five methods with full coverage** | **37 / 37** | **1,826** | **838** | **6,376** | **1,922** | **1,567 / 41 ms** |

The five full-coverage results total roughly **210 grouped Graphify tokens**, **481 compact `rg` tokens**, and **1,594 full-line `rg` tokens** at four UTF-8 bytes per token. This is an output-size estimate. The benchmark did not measure billed tokens or the cost of opening and verifying source.

All 24 missed locations used Laravel's `app(...)` resolver inline. For example, the LTO method was called this way from the DND operational-status controller, the permits document request service, and a feature test. A depth-two lookup for `siteFileMeta` found the upstream `build` method through `buildEngineeringPlanRows`. Its result listed one location for `build`, and source search found another path through `buildProjectFileRows`.

## Graphify's full-corpus comparison

Graphify's built-in benchmark estimated **1,609 tokens per query** over five bundled questions and **268,266 tokens** for loading the whole corpus, a **166.7×** ratio. Its baseline is the whole corpus. The direct-caller table uses scoped source search as the baseline.

## Reproduce

Run these commands from the repository root and substitute each target's path and method from the table. Repeat each process six times, discard the first run, and take the median of the remaining five per method. Timing includes process startup. Count stdout as UTF-8 with LF line endings. Compare distinct file and line pairs and confirm receivers in source. The searches cover literal `->` and `::` call sites in tracked or otherwise searchable PHP files under `app`, `routes`, and `tests`.

```powershell
$graphify = '.\storage\app\private\codex-tools\graphify\bin\graphify.exe'
$env:GRAPHIFY_BACKEND = 'none'
$env:GRAPHIFY_QUERY_LOG_DISABLE = '1'
$env:PYTHONUTF8 = '1'
& $graphify update .
& $graphify benchmark graphify-out/graph.json

$symbol = 'app/Services/Dnd/CompletedDealerDossier.php::.siteFileMeta()'
& $graphify affected $symbol --graph graphify-out/graph.json --depth 1 --relation calls
pwsh -NoProfile -File .\tools\graphify-callers.ps1 $symbol -Depth 1

$searchArgs = @('--no-config', '--color', 'never', '--no-heading', '--path-separator', '/',
    '-nH', '-g', '*.php', '-e', '(?:->|::)siteFileMeta\s*\(', 'app', 'routes', 'tests')
rg @searchArgs
rg --only-matching --replace '' @searchArgs
```
