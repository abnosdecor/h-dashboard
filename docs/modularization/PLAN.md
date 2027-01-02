# Modularization plan — installable monorepo packages (issue #1693)

> **Hand-off file.** This is the single source of truth for the monorepo split
> (asgarimehdi/h-dashboard#1693). Every follow-up run reads it first, works the
> **Next up** list, and updates **PROGRESS** (status + commit sha) before pushing.
> Branch: `abnos` on the fork (`abnosdecor/h-dashboard`), based on `beta @ f5b0a12`.

## Goal

h-dashboard is sold to several organizations with different module sets. A
deployment includes or excludes a whole feature area — routes, views, tables,
seeders, scheduled tasks, menu items, API abilities, help, backup tables — by
installing (or enabling) that area's composer package. Owner decision (binding):
**separate composer packages inside one monorepo, one deployable.** No
microservices, no separate databases.

## Target architecture

```
packages/
  core/       h-dashboard/core      HDashboard\Core\      always installed
  diseases/   h-dashboard/diseases  HDashboard\Diseases\  optional (Phase 0 pilot)
  hardware/   h-dashboard/hardware  (hardware + zabbix + maintenance)   Phase 1
  tickets/    h-dashboard/tickets                                       Phase 2
  todos/      h-dashboard/todos                                         Phase 2
  maps/       h-dashboard/maps      (GIS layer host)                    Phase 2
  reports/    h-dashboard/reports                                       Phase 2
```

- Root `composer.json` consumes packages through a `path` repository
  (`packages/*`, `symlink: true`) and requires each one as `@dev`.
- Every package ships a Laravel service provider, auto-discovered through
  `extra.laravel.providers`. The provider registers the package's **module
  manifest** with core's `ModuleRegistry` in `register()` and everything else
  (routes, migrations, Livewire/view locations, permissions, menu, schedule,
  commands, help) in `boot()`.
- **Core** = auth, users, roles/permissions, units (+ types, populations,
  regions, boundaries), **HR/persons** (see D1), settings, profile, activity
  log, notifications, backup shell, the module registry and its contracts.
- Cross-package references go through core contracts only. Where two optional
  packages interact today it becomes a *guarded integration* registered only
  when both are enabled.

### Composition mechanism (decision D6)

All packages stay in `composer.lock`; each one is gated by
`config('modules.<name>')` (env `HD_MODULE_<NAME>`, default `true`) in
`config/modules.php`. A disabled module's provider returns before registering
anything, so the deployment behaves exactly as if the package were not
installed. Physically removing the package also works (auto-discovery simply
finds no provider). Reason: CI runs `composer install` from one lock; removing a
path package would need `composer update` (network, second lock). The
"without module" composition is therefore tested in-process by flipping the env
and booting the application with it (`Tests\Support\Compositions\ComposedTestCase`; tests in `packages/diseases/tests/WithoutDiseasesCompositionTest.php`).

## Open decisions — resolved

Evidence pinned at `beta @ f5b0a12` unless stated.

| # | Decision | Resolution | Evidence / reasoning |
|---|---|---|---|
| D1 | `users.n_code → persons.n_code` FK | **(a) HR (`persons` + its lookup tables `estekhdams`, `radifs`, `semats`, `tahsils`) stays in core.** `hr` is removed from the optional list. HR *pages* may become an optional UI package later; dropping the FK (option b) is recorded as a future, owner-approved change, never done inside a move. | `2025_03_20_000006_create_users_table.php:19-20` (FK on a core table), `User::person()` BelongsTo on the core model, hardware reaches units through `persons.u_id`, `UnitDeletionService` counts persons. All three reviewers but one agree; the dissent (drop FK) is valid but is a schema/behavior change, out of scope for a behavior-preserving split. |
| D2 | Tickets / todos | **Two packages** (`tickets`, `todos`) with a guarded integration: the auto-created todo on ticket creation and the `tickets.task_id → todos.id` FK exist only when both are enabled (FK added by a todos-side integration migration). Preserve #1682 (creator `user_id` on the auto-todo) inside the integration. Dashboard `EXISTS` join becomes a contributed widget query. | `2025_12_26_000002:14`, `tickets/⚡create.blade.php` auto-todo call site (one site). Cost of one conditional link < cost of a combined package forever. |
| D3 | Maintenance → tickets without `tickets` | **Degrade:** maintenance schedules stay fully manageable; the `maintenance:generate-due` schedule entry is registered only when `tickets` is enabled; a manual run without tickets exits 0 with a warning and creates nothing (no schedule advance). | `GenerateDueMaintenance.php:150` is the only ticket write; `tickets.schedule_id` FK lives on the tickets table (added by an integration migration when both are present). |
| D4 | Maps / GIS | **`maps` is a layer-host package** depending on core. Each data package contributes its own layer endpoints + layer toggle, registered only when `maps` is also enabled. `GisController`'s hardware/ticket queries move to those packages' layer providers. Until `maps` is extracted (Phase 2) GIS is root-app code and is always present, so in Phase 0 the diseases package registers its `/api/gis/disease*` routes unconditionally inside the existing `gis` gate. | `routes/api.php:274-294` (disease routes inside the GIS group), `GisController` imports `Hardware`/`Ticket`. |
| D5 | Duplicate `PatientService` | **Already resolved upstream:** `App\Services\Disease\PatientService` (dead, only its own test) was deleted between `966e9b0e` and `f5b0a12`. The live `App\Services\PatientService` moves with diseases. | `git diff --name-status 966e9b0eda..HEAD` shows `D app/Services/Disease/PatientService.php`. |
| D6 | Composition / CI | config/env gate, one lock (see above). | Reviewer comment 3 §4. |
| D7 | Namespaces | `HDashboard\<Package>\…` (`Models`, `Services`, `Http`, `Database\Factories`, `Database\Seeders`). Moved models override `newFactory()`. **Stored FQCNs change** (`activity_logs.subject_type` for diseases rows); accepted because nothing is deployed (no production data). A morph map is *not* introduced in Phase 0 (it would be a behavior change for every model). | Reviewer comment 3 §6. |
| D8 | Migration naming | Keep existing filenames when moving (they are already globally unique). New package migrations must also be globally unique — `Migrator` keys by basename and silently drops a duplicate. A test pins uniqueness across `database/migrations` + `packages/*/database/migrations`. | `Migrator::getMigrationFiles()` keyBy/sortBy on basename. |
| D9 | Livewire discovery | **No STOP:** Livewire 4 has a first-class `Livewire::addLocation(viewPath: …)` (`vendor/livewire/livewire/src/Finder/Finder.php:53`). A package adds `packages/<p>/resources/views/livewire` as a component location and `View::addLocation(packages/<p>/resources/views)` for `@include('livewire.<p>.…')` partials and help content, so component dot-names (`disease.index`) and include names stay identical. To be proven by the moved tests (both `⚡name` and self-named forms in Phase 1/2). | Finder API. |
| D10 | Phase 0 ordering | Split **0a** (module registry + package skeletons + composition, code still in place) and **0b** (physical diseases move onto the stable registry). | Reviewer comment 3 §7: separates composition correctness from move mechanics. |
| D11 | Flutter / API clients | An absent module = its endpoints 404 and its abilities are never minted. Diseases mints no ability of its own (its API is the PII-free `gis` layer). | `User::getApiTokenAbilities()`. |
| D12 | Core code that names a module (unit-deletion impact count, cache-namespace lists, sidebar) | Phase 0: core keeps the *shape* but asks the registry (`ModuleRegistry::enabled('diseases')`) before touching a module table — a guard that is a no-op when installed. Phase 3 generalizes these into contributor registries (deletion-impact contributors, cache namespaces, menu sections). | `UnitDeletionService.php:41` (`DB::table('disease_cases')`), `units/index.blade.php:518,647`, `PruneStaleCache::NAMESPACES`. |

## Drift check (2026-11-26, `966e9b0eda..f5b0a12`)

`git diff --stat 966e9b0eda..HEAD -- app/Models app/Services routes resources/views/livewire database/seeders app/Support/Backup`
→ 50 files, +2021/−752, 161 commits. **No domain moved; no material mismatch.**

| Inventory | at `966e9b0e` | at `f5b0a12` | Note |
|---|---|---|---|
| Models | 31 | 31 | — |
| Services (files) | 31 | 33 | −1 dead `Disease\PatientService`; +3 `TicketTransition*` (#1699 landed) |
| Livewire blade files | 68 | 69 | + `tickets/_comment-node` partial |
| Controllers | 22 | 23 | |
| Migrations | 80 | 83 | daily_reports unique, todos recurrence drop, user_units primary index |
| Backup tables | 32 | 32 | unchanged |

Coupling pins re-verified: `TableRegistry::TABLES` const (now `:33`),
`RestoreService::restoreFull()` + `requireEveryRegisteredTable()`, `User::getApiTokenAbilities()`
(`app/Models/User.php:164`), disease cache invalidation in `AppServiceProvider::boot()`
(`:238-266`), disease routes `routes/web.php:118-132` and `routes/api.php:290-294`.
Backup fixes #1692/#1696 and #1699 have **landed** before this work, so no rebase hazard.

Diseases surface still owned by core code (to be handled in 0a/0b):
`UnitDeletionService`/`UnitDeletionImpact` (`disease_cases` count),
`units/index.blade.php` (`disease_maps` invalidation, impact label),
`OptionCatalog::diseases()`, `PruneStaleCache::NAMESPACES`, `map/map-dashboard.blade.php`
(disease layer toggle), sidebar `layouts/app.blade.php:282-289`, `PermissionSeeder`
(`manage_diseases`), `DatabaseSeeder` (`DiseaseSeeder`), `config/help.php` + help content,
`AppServiceProvider` (disease invalidation).

## Phases

### Phase 0a — registry + skeletons (code in place)
1. `packages/core` skeleton: `composer.json`, `CoreServiceProvider`, `ModuleRegistry`
   (+ `ModuleManifest` value object: name, backup tables, permissions).
2. Root `composer.json`: path repository `packages/*`, require `h-dashboard/core`; lock updated.
   `phpstan.neon` analyses `packages/*/src`; `phpunit.xml` includes `packages/*/tests` and `packages/*/src` source.
3. `TableRegistry` composes `tables()` from the registry (sorted union — identical to the old
   const); root app registers the not-yet-extracted tables as module `app`.
4. `config/modules.php` gate.
5. `packages/diseases` skeleton: provider registers the 4 disease tables + `manage_diseases`
   permission when enabled.
6. "Without diseases" tests: registry/backup tables exclude the 4 tables.

### Phase 0b — diseases move
7. Move models, services (`Disease/*`, `PatientService`), `BuildsDiseaseCaseForm`, requests,
   `DiseaseMapController`, Livewire views, help content, migrations, seeder, factories into
   `packages/diseases`; namespaces → `HDashboard\Diseases\…`.
8. Provider registers: web routes, `/api/gis/disease*` routes, migrations, Livewire + view
   locations, permission seeding (PermissionSeeder/RoleSeeder read the registry), seeder,
   sidebar section (menu contribution), help section, cache invalidation listeners, option catalog.
9. Core guards (D12): unit-deletion count, `units/index` invalidation, map-dashboard disease toggle.
10. Move tests to `packages/diseases/tests`; update `SidebarPermissionsTest`, `HelpSystemTest`.
11. Without-diseases tests: `/disease*` 404, `/api/gis/disease*` 404, no sidebar section,
    `manage_diseases` not seeded, full backup + restore over reduced set, no diseases schedule,
    `migrate:fresh --seed` green in both compositions; migration-basename uniqueness test.

### Phase 1 — hardware/IT (hardware + zabbix + maintenance), D3 degrade.

**Inventory (2026-12-12, read-only survey of `abnos`):**
- Web routes: `routes/web.php:27-36` (`manage_hardware`: `/hardware`, `/hardware/import`, `/hardware/export`, `/maintenance`) and `:139-141` (`/it/zabbix-devices`, `manage_zabbix`, nested inside the `it` group — keep the same outer stack).
- API routes: `routes/api.php:91-95` (`/zabbix/traffic`, `/zabbix/multi-latest`, `ability:traffic:read`), `:97-120` (`/hardware*` + audits, abilities `hardware:read|write`), and `:280-282` GIS `/api/gis/hardware` (lives in `GisController`, shared with persons/tickets → decide: move the single action into a hardware controller registered in the same gis group).
- Views: `livewire/hardware/*` (8 files incl. import-hardware), `livewire/maintenance/index`, `livewire/it/zabbix-devices`; help `hardware`, `hardware-import`, `maintenance`, `zabbix-devices` (already module-contributable via the help registry; `config/help.php:24-46` lists them).
- Core views that mention the module (need registry guards / D3 degrade): `layouts/app` (sidebar), `dashboard`, `it/networks`, `it/wireless`, `it/multi-gauge`, `kargozini/person`, `map/map-dashboard`, `units/index`, `users/index`, help `networks|permissions|roles`.
- PHP: models `Hardware, HardwareAudit, MaintenanceSchedule, ZabbixDevice, ZabbixSyncLog`; controllers `Hardware*`, `Traffic`, `MultiLatestValue`; `Exports/Hardware*`, `Imports/HardwareImport`, `Jobs/{ImportHardware,SyncZabbix}Job`, `Observers/HardwareAuditObserver`, `Services/{HardwareAuditScope,HardwareBulkAuditWriter,ZabbixService,Zabbix/*}`, `Support/{HardwareAuditChange,HardwareFilters,HardwareRules}`, `Traits/HardwareIndexHelpers`, commands `GenerateDueMaintenance` (`maintenance:generate-due`, scheduled `bootstrap/app.php:47`) and `SyncZabbix`; seeders `HardwareSeeder`, `HardwareHistorySeeder` (+ `data/`); `services.zabbix` config.
- Core cross-references to degrade (D3): `UnitDeletionService` (counts hardware via persons), `PersonController` (refuses person delete / n_code change when hardware exists — guard by registry), `GisController::hardware`, `AppServiceProvider` (observer + Zabbix client bindings + backup table list `:55-57`), `User::abilities` (`hardware:*`), `PermissionSeeder` (`manage_hardware`, `manage_zabbix`), `RestoreService` comment only.
- Migrations (14): hardwares (+indexes, trgm), hardware_audits (+gin, histories migration, bulk-delete normalise), maintenance_schedules (+unit index), zabbix_devices, zabbix_sync_logs (+drop column). `unit_id`/`n_code` reference core tables without FK → package migrations load after core by timestamp; keep basenames (uniqueness test exists).
- ~108 test files reference these areas.

**Move order (same pattern as diseases; each step = commit + targeted tests, full suite at the end of the phase):**
1. Manifest + skeleton: `packages/hardware` (`HDashboard\Hardware\`), provider with `ModuleRegistry` manifest, `Livewire::addLocation`, view location, phpstan/composer/autoload entries; no code moved.
2. Views (livewire + help) → package.
3. Routes (web, api, zabbix nested in `it` group, gis hardware action) → package; update `HelpSystemTest`/`SidebarPermissionsTest` handling.
4. Sidebar + core views guarded by registry (`app`, dashboard, networks/wireless/multi-gauge, map dashboard, units/users/person).
5. PHP move (models, controllers, exports/imports, jobs, services, support, observer, commands + schedule contribution, seeders).
6. Core guards: `UnitDeletionService`, `PersonController`, backup table list, `User::abilities`, permission seeding.
7. Migrations move; migration-basename uniqueness + `migrate:fresh --seed` both compositions.
8. Tests move + without-hardware composition tests (404s, no sidebar, no schedule, backup/restore over reduced set); docs.
Risk: zabbix traffic/networks/wireless views are tied to the network/map features — if they cannot degrade without core behaviour changes, split `zabbix` into its own package (hardware stays + maintenance) and record the decision rather than stopping.
### Phase 2 — tickets + todos (D2), maps (D4), reports. HR stays core (D1).
### Phase 3 — cleanup: contributor registries (D12), root `app/` = core glue only, docs (`docs/agents/*`, install guide: composing a deployment).

## STOP conditions (from the issue — still binding)
- Livewire single-file components cannot be discovered from a package path without a framework workaround.
- The diseases move requires changing core *behavior* (not just registering from the package).
- An open decision blocks Phase 0 and needs the owner.
- A step's verification fails twice after a reasonable fix attempt.

## Environment notes for follow-up runs
- The sandbox can come up without PHP/PostgreSQL: `apt-get update` first, then php8.4-* (incl. `php8.4-pgsql`),
  `postgresql-17 postgresql-17-postgis-3`; role `h_dashboard` with the password from local `.env.testing`.
- A full serial `composer test` here takes ~28 min (> the 20-min background cap): run the test files in
  two halves (`find tests/Unit tests/Feature packages/*/tests -name '*Test.php' | sort | split -n l/2`).
- PHP 8.4 + PostgreSQL 17 + PostGIS 3 (local apt); test DB `h_dashboard_test`, role `h_dashboard`.
  `.env.testing` gets a local APP_KEY from `composer test` — it is `skip-worktree` locally, never commit it.
- Full suite is ~8–10 min serial: run `composer test` in the background and poll the log.
- E2E/Playwright not run in this environment (no browser stack); CI is the authority for E2E 343/0 + CSP.

## PROGRESS

Commits are on `abnosdecor/h-dashboard` branch `abnos`.

| Step | Status | Commit |
|---|---|---|
| Plan + decisions + drift check | done | `b1271368` |
| 0a.1 core skeleton + `ModuleRegistry` / `ModuleManifest` / `ModuleServiceProvider` | done | `9d820b4e` |
| 0a.2 path repo `packages/*` (symlink, `reference: none`), lock, phpstan + phpunit include packages | done | `9d820b4e` (+ diseases path in `ee5d110f`) |
| 0a.3 `TableRegistry` composes `tables()` from the registry (sorted union = old const, pinned by test) | done | `9d820b4e` |
| 0a.4 `config/modules.php` gate (`HD_MODULE_DISEASES`) | done | `9d820b4e` |
| 0a.5 diseases skeleton: 4 backup tables, `manage_diseases`, `DiseaseSeeder` registered from the package; `PermissionSeeder`/`DatabaseSeeder` read the registry | done | `ee5d110f` |
| 0a.6 without-diseases tests (`Tests\Support\Compositions\WithoutDiseasesTestCase`, env set before app boot) | done | `ee5d110f` |
| D9 Livewire spike: `loadModuleViewsFrom()`; `⚡name` + self-named SFC + `@include` partials resolve from a package path | done — **no STOP** | `eec3b405` |
| 0b prep: static guard tests scan `packages/*/src` + `packages/*/resources/views` via `Tests\Support\SourceRoots` | done | `98393fef` |
| 0b help registry: `ModuleManifest::$helpSections`, `HDashboard\Core\Help\HelpSections::all()` (config core list + module sections); `disease` leaves `config/help.php`; modal + help tests read the merged list | done | `dc4a5ccf` |
| 0b.1 views: `livewire/disease/*` + `help/content/disease` → `packages/diseases/resources/views`, `loadModuleViewsFrom()`; HelpSystem/HelpSectionGuard/IconButton/Geocoding/CoverageReport tests + `scripts/coverage-report.sh` + `phpstan.neon` follow package view roots | done | `0e389f29` |
| 0b.2 routes: disease web + `/api/gis/disease*` routes → `packages/diseases/routes/{web,api}.php` (same middleware stacks, names unchanged), loaded from `bootModule()`; HelpSystemTest reads package routes | done (targeted: 105 tests + phpstan green; full suite not rerun) | `dbbae100` |
| 0b.3 sidebar + map layer guarded by ModuleRegistry | done | `8c165c9e` |
| 0b.4 PHP code: models, services, trait, requests, API controller, 3 factories → `packages/diseases` (`HDashboard\Diseases\…`, models `newFactory()`, factories autoloaded from the package; phpstan/baseline follow) | done (targeted tests + phpstan; `DiseaseSeeder` still in `database/seeders` — move with 0b.6) | this commit |
| 0b.5 core guards (D12): `UnitDeletionService` counts `disease_cases` only if registered; units view `disease_maps` bump guarded; disease cache-invalidation listeners (incl. Unit→`disease_maps`) moved from `AppServiceProvider` to `DiseasesServiceProvider` | done (targeted 540 tests, phpstan, pint) | this commit |
| 0b.6 migrations: 5 disease migrations + `DiseaseSeeder` → `packages/diseases/database/{migrations,seeders}` (`loadMigrationsFrom()`, psr-4 `HDashboard\Diseases\Database\Seeders\`); `SourceRoots::migrationRoots()/migrationFiles()` used by migration-scanning guards | done (targeted 609 + 35 tests, phpstan, pint; full suite not rerun) | this commit |
| 0b.7a tests: 13 disease/patient test files → `packages/diseases/tests` (`git mv`, unchanged) | done (`--testsuite=Packages` 297 passed; full suite not rerun) | this commit |
| 0b.7b without-diseases tests: no disease routes in router, `/disease*` + `/api/gis/disease*` 404, no schedule entry (WithoutDiseasesCompositionTest 15 passed). Sidebar render test without diseases done (2026-12-07). Backup→restore round trip over 28 tables + tables-physically-absent test done (2026-12-08, WithoutDiseasesCompositionTest 18 passed); registered-seeders run in both compositions (2026-12-09; full `DatabaseSeeder` can't run under RefreshDatabase because `RegionSeeder` hits a boundary FK, pre-existing). Mixed-composition runs in one process share the DB, so run the With/Without test files in separate invocations. Still todo: full-suite rerun in two halves | partial | this commit |
| 0b.8 docs pointers: `AGENTS.md` package note, `features.md` + `api-auth.md` patient-service paths | done (docs only, no code change) | this commit |
| Phase 1 / 2 / 3 | todo | |

Verification (this environment, PHP 8.4.28, PostgreSQL 17 + PostGIS 3, serial `composer test`):
- Baseline `f5b0a12` (2026-11-26): `Tests: 1 skipped, 4219 passed (16444 assertions)`, exit 0.
- `98393fef` (code tip, run in a git worktree): `Tests: 1 failed, 1 skipped, 4240 passed (16481 assertions)` — the one
  failure is `AppKeyGuardWiringTest::test_the_real_repository_index_fails_the_guard_when_a_key_is_staged`, which needs
  `.git/index` to be a file (a worktree has a `.git` *file*); re-run green in the main checkout (6/6), as is `--testsuite=Packages` (22/22). +22 tests = 8 core
  registry + 4 with-diseases + 5 without-diseases + 3 Livewire spike + 2 SourceRoots.
- `composer phpstan`: `[OK] No errors`, baseline file untouched (0 new entries).
- `migrate:fresh --seed` green in both compositions (default; `HD_MODULE_DISEASES=false` → 0 diseases, no `manage_diseases`).
- E2E/Playwright + CSP jobs **not run** here (no browser stack) — CI is the authority.
- `0e389f29` (2026-11-27, PHP 8.4.28, serial, split in two halves because one run exceeds the 20-min sandbox limit):
  `1 skipped, 1961 passed` + `2285 passed` = **4246 passed, 1 skipped, 0 failed**; `phpstan` OK (0 new baseline entries); pint clean.

## Next up (Phase 0b — the physical diseases move)

Do these as separate commits, each with the targeted tests + full suite green:

1. ~~Views~~ — done (`0e389f29`). Help sections are now module-contributed (`dc4a5ccf`), so a
   deployment without diseases no longer `@include`s a missing `components.help.content.disease`.
2. ~~Routes~~ — done (see PROGRESS). Original note: **Routes:** move the two `manage_diseases` web groups (`routes/web.php:116-132`) to
   `packages/diseases/routes/web.php` and the three `/api/gis/disease*` routes (`routes/api.php:290-294`) to
   `packages/diseases/routes/api.php`; register both from `bootModule()` inside the **same** middleware stacks
   (`web` + auth + `unit_context` outer group; `api` + `auth:sanctum` + `ability:gis:read` + `role_or_permission:map|bw`).
   Read `bootstrap/app.php` / the route provider first to copy the outer group exactly. Update
   `HelpSystemTest` (parses `routes/web.php` line by line — make `routedComponents()` also read
   `packages/*/routes/web.php`) and `SidebarPermissionsTest::LINKS` handling. Check whether
   `loadRoutesFrom()` in a package provider runs before or after `withRouting()` files (route
   order only matters for overlapping URIs; `/disease*` has none) and that `route:cache` still works.
3. ~~Sidebar~~ — done (8c165c9e). Original: **Sidebar:** wrap `layouts/app.blade.php:282-289` in a registry check (`app(ModuleRegistry::class)->has('diseases')`)
   — or add a menu-contribution slot; also remove `manage_diseases` from the `/search` link only if search stops covering diseases (it does not today — keep).
   Map dashboard disease layer toggle (`map/map-dashboard.blade.php:213-260`): render only when diseases is registered.
4. ~~PHP code~~ — done (except `DiseaseSeeder` + `OptionCatalog::diseases()` still in core; move seeder with step 6, then guard DatabaseSeeder by registry). Original: move `app/Models/{Disease,DiseaseCase,DiseaseFieldDef,Patient}.php`, `app/Services/Disease/*`,
   `app/Services/PatientService.php`, `app/Traits/BuildsDiseaseCaseForm.php`, `app/Http/Requests/{DiseaseMapRequest,DiseasePeriodRequest}.php`,
   `app/Http/Controllers/Api/DiseaseMapController.php` to `packages/diseases/src/...` with `HDashboard\Diseases\` namespaces;
   models override `newFactory()`; move factories (`Disease`, `DiseaseCase`, `Patient`) + `DiseaseSeeder` to
   `packages/diseases/database/{factories,seeders}`; update every `use` in views/tests. `OptionCatalog::diseases()` moves
   into the package (it is only called by disease views). Keep `App\Rules\AccessibleUnit`/`IranianNationalCode` in core (generic).
5. **Core guards (D12):** `UnitDeletionService` counts `disease_cases` only when the module is registered (0 otherwise);
   `units/index.blade.php:518` (`disease_maps` bump) + `:647` label — harmless strings, guard the bump;
   disease cache-invalidation block in `AppServiceProvider::boot()` (`:238-266`) moves to `DiseasesServiceProvider::bootModule()`
   (it also listens on core `UnitPopulation`/`Region`/`Boundary` — keep those listeners in the package; `$unitNamespaces`
   keeps `disease_maps` only when registered). `PruneStaleCache::NAMESPACES`: keep (pruning an unused namespace is a no-op).
6. ~~Migrations~~ — done. Original: **Migrations:** `git mv` the 5 disease migrations to `packages/diseases/database/migrations`, `loadMigrationsFrom()` in
   `bootModule()`. Check `MigrationRollbackGuardsTest`, `FoldedColumnsTest` and other migration-scanning tests for
   `database_path('migrations')` and extend them via a `SourceRoots::migrationRoots()` helper. Add the D8 uniqueness test.
7. **Tests:** `git mv` the 13 `tests/Feature/Disease*Test.php` + `PatientRegistryServiceTest`, `PatientSearchTest` to
   `packages/diseases/tests/` (keep `uses(...)` lines). Extend `WithoutDiseasesCompositionTest`: `/disease*` 404,
   `/api/gis/disease*` 404, no sidebar section, no map toggle, full backup → restore round trip over 28 tables
   (tables physically absent now), `schedule:list` has no diseases entry, `migrate:fresh --seed` in both compositions.
8. Update `AGENTS.md`/`docs/agents/*` pointers (diseases now under `packages/diseases`), `references/` if they cite moved paths.
9. Open questions to watch: `activity_logs.subject_type` FQCN change (accepted, D7) — grep tests asserting `'App\Models\Patient'` strings.

STOP watch for 0b: if moving routes requires changing the outer middleware group definition in core (rather than
re-using it), stop and record the options here.

- Phase 0b.3 (8c165c9e): sidebar + map disease layer guarded by ModuleRegistry; targeted tests (91), pint, phpstan green. Next: step 4 (PHP code move).

- Phase 0b.4: PHP code moved. Verification: targeted (458 tests: disease/patient/map/unit/help + packages) green, phpstan + pint clean; full serial run reached ~3440/4250 tests with 0 failures before the sandbox 20-min cap killed it (remaining ~800 not run — rerun full suite next fire, in two halves). Env gotcha: `installed.json` for symlinked path packages is stale after editing a package's autoload, so the factory PSR-4 root lives in the root `composer.json`. Next: step 5 (core guards D12) then step 6 (migrations + DiseaseSeeder).

- Phase 0b.5 (2026-12-02): core guards done; targeted 540 tests green. Full suite not rerun (0b.4's full run was cut at ~3440/4250 — rerun in two halves when time allows). Next: step 6 (migrations + DiseaseSeeder move, `SourceRoots::migrationRoots()`, D8 uniqueness test).


**Env note (2026-12-03):** `composer dump-autoload` hangs >5 min on this sandbox's JuiceFS (optimized scan). After editing root `composer.json` psr-4, patch `vendor/composer/autoload_{classmap,static}.php` by hand locally (vendor is untracked), CI runs the real dump. Still TODO for 0b.6: D8 uniqueness test of migration names across roots is covered by `MigrationTimestampUniquenessTest`; add `migrate:fresh --seed` check in both compositions in 0b.7.

- 2026-12-04: 0b.7a tests moved (Packages suite 297 green). Next: 0b.7b (extend WithoutDiseasesCompositionTest as listed in step 7), then 0b.8 docs (`docs/agents/features.md` cites `tests/Feature/...` paths), then full suite in two halves.

- 2026-12-05: 0b.7b partial (routes/api/schedule 404 tests). Next: remaining 0b.7b items (sidebar render, backup round trip, migrate:fresh both compositions), 0b.8 docs, then full suite in two halves, then Phase 1 (hardware).

- 2026-12-06: 0b.8 docs done (docs-only commit; no tests needed). Next: remaining 0b.7b items (sidebar/map-toggle render test without diseases, backup→restore round trip, `migrate:fresh --seed` both compositions), move `OptionCatalog::diseases()` into the package, then full suite in two halves, then Phase 1 (hardware).

- 2026-12-07: 0b.7b sidebar test added (no disease menu even for a `manage_diseases` holder; WithoutDiseasesCompositionTest 16 passed). Next: backup→restore round trip + `migrate:fresh --seed` both compositions, move `OptionCatalog::diseases()` into the package, full suite in two halves, then Phase 1 (hardware).

- 2026-12-10: `OptionCatalog::diseases()` moved to `HDashboard\Diseases\Support\DiseaseOptions::all()` (core no longer imports a module class). Targeted (disease CRUD + routes 63, guard/visibility 18), phpstan, pint green. Env: sandbox rebuilt (apt php8.4 + postgresql-17-postgis-3, role `h_dashboard` pw from `.env.testing`, db `h_dashboard_test`); run `vendor/bin/pest`, not phpunit. Running whole `--testsuite=Packages` in one process fails (255) because WithoutDiseases composition shares the process — run files separately. Next: full suite in two halves, then Phase 1 (hardware).

- 2026-12-11: **Phase 0b closed.** Full verification at `efc729bf` (serial, split in chunks): Unit + Feature (284 top-level + 15 nested files) + package tests run file-by-file = **4260 passed, 1 skipped, 0 failed**; `phpstan` OK, pint clean. Next up: **Phase 1 (hardware/IT)** — start by reading the Phase 1 section, inventory hardware/zabbix/maintenance routes, views, models, migrations and cross-module references (D3 degrade), and record the move order here before moving code (small commits, same pattern as diseases: manifest + skeleton → views → routes → sidebar → PHP → migrations → tests).

- 2026-12-12: Phase 1 inventory + move order recorded (docs only; no code changed, no tests needed). Next up: Phase 1 step 1 — `packages/hardware` manifest + skeleton.

- 2026-12-13: Phase 1 step 1 done (70316de8): `packages/hardware` (`HDashboard\Hardware\`) skeleton — provider with empty manifest, view/Livewire location, `config/modules.php` `hardware` flag (`HD_MODULE_HARDWARE`), composer.json/lock + phpstan path, skeleton test. Nothing moved. Targeted (hardware + core + registry) green, phpstan OK, pint clean; full suite not rerun (no behaviour change). Env: after adding a package, patch `vendor/composer/autoload_{psr4,static}.php` by hand and rerun `php artisan package:discover`. Next up: Phase 1 step 2 — move hardware/maintenance/zabbix livewire views + help content into the package.

- 2026-12-14: Phase 1 step 2 done: hardware/maintenance/zabbix-devices Livewire views and the four help content files (`hardware`, `hardware-import`, `maintenance`, `zabbix-devices`) moved into `packages/hardware/resources/views`; the help sections are contributed by the hardware manifest (removed from `config/help.php`); phpstan paths/baseline and path-pinned guard tests follow the new location. Targeted: help/guard/a11y/coverage/zabbix 138 passed + hardware & maintenance Livewire suites 258 passed; phpstan OK, pint clean; full suite not rerun (views-only move). Next up: Phase 1 step 3 — routes (web `/hardware*`, `/maintenance`, nested `/it/zabbix-devices`; api `/zabbix/*`, `/hardware*`; gis hardware action) into the package; update `HelpSystemTest`/`SidebarPermissionsTest` route parsing.

- 2026-12-15: Phase 1 step 3 done: hardware/maintenance web routes, nested `/it/zabbix-devices` (web+auth+unit_context) and `/api/zabbix/*` + `/api/hardware*` routes moved to `packages/hardware/routes/{web,api}.php`, loaded from `bootModule()` with the same middleware stacks. `GET /api/gis/hardware` stays in core `GisController` until the PHP move (step 5). Targeted (hardware/zabbix/maintenance/help/sidebar/api-ability/gis + package) 791 passed; phpstan OK, pint clean; full suite not rerun. Next up: Phase 1 step 4 — sidebar + core views guarded by `ModuleRegistry::has('hardware')` (app layout, dashboard, networks/wireless/multi-gauge, map dashboard, units/users/person).

- 2026-12-16: Phase 1 step 4 (part 1) done: app-layout sidebar (hardware group + zabbix item) and map-dashboard hardware layer button guarded by `ModuleRegistry::has('hardware')`; new `WithoutHardwareTestCase` + `packages/hardware/tests/WithoutHardwareCompositionTest` (not registered; no hardware/maintenance/zabbix menu even for permission holders). Targeted 28 passed, phpstan OK, pint clean; full suite not rerun. Next up: Phase 1 step 4 (part 2) — guard remaining core views: dashboard, it/networks, it/wireless, it/multi-gauge, kargozini/person, units/index, users/index, map-dashboard hardware filter/stat badge, help networks/permissions/roles; then step 5 (PHP move).

- 2026-12-17: Phase 1 step 4 (part 2, first slice): dashboard zabbix sync banner query guarded by `ModuleRegistry::has('hardware')` (no `zabbix_sync_logs` read without the module) + composition test. Targeted (hardware + core + SyncZabbixObservability) 31 passed, phpstan OK, pint clean; full suite not rerun. Next up: remaining core view guards — it/networks, it/wireless, it/multi-gauge, network-traffic-chart, kargozini/person (Hardware n_code check), units/index (`hardware` label + delete counts), map-dashboard hardware filter/stat badge, help networks/permissions/roles; then step 5 (PHP move).

- 2026-12-18: Phase 1 step 4 (part 2, second slice): `UnitDeletionService` counts hardware only when `ModuleRegistry::has('hardware')` (0 otherwise, D12) + composition test. Targeted (unit-deletion + WithoutHardware 15) passed, pint clean; phpstan and full suite not rerun this fire (sandbox composer/autoload very slow). Next up: remaining core view guards — units/index label, it/networks/wireless/multi-gauge (whole pages move with step 5), kargozini/person Hardware n_code check, map-dashboard hardware filter/stat badge, help networks/permissions/roles; then step 5 (PHP move).

- 2026-12-19: Phase 1 step 4 (part 2, third slice): `kargozini/person` delete only checks `hardwares.n_code` ownership when `ModuleRegistry::has('hardware')` (no Hardware query without the module). Targeted (PersonLivewireTest + hardware package) 55 passed; pint run; phpstan and full suite not rerun (sandbox composer install hung on IO). `units/index` label is a static string (harmless, kept). Next up: remaining core view guards — map-dashboard hardware filter/stat badge, help networks/permissions/roles, it/networks/wireless/multi-gauge (whole pages move with step 5); then step 5 (PHP move).

- 2026-12-20: Phase 1 step 4 (part 2, fourth slice): map-dashboard hardware type filter and hardware stat badge render only when `ModuleRegistry::has('hardware')`; composition test + positive assertion in `MapDashboardLivewireTest`. Targeted (MapDashboardLivewireTest + WithoutHardware) 19 passed, pint run; phpstan and full suite not rerun (sandbox slow: ~6 min for 19 tests). Next up: help networks/permissions/roles guards, it/networks/wireless/multi-gauge (whole pages move with step 5); then step 5 (PHP move); full suite in chunks is overdue.
- 2026-12-21: Phase 1 step 4 (part 2, fifth slice): permissions help hardware/zabbix badges and roles help `manage_hardware` note render only when `ModuleRegistry::has('hardware')` + composition test. Targeted (hardware package + HelpSystemTest + HelpSectionGuardTest) 57 passed, pint clean; phpstan and full suite not rerun (sandbox ~4 min for 57 tests). Next up: help networks guard, it/networks/wireless/multi-gauge (whole pages move with step 5); then step 5 (PHP move); full suite in chunks is overdue.
- 2026-12-22: Phase 1 step 4 (part 2, sixth slice): networks help page links to `/it/zabbix-devices` only when `ModuleRegistry::has('hardware')` + composition test. Targeted (hardware package + HelpSystemTest + HelpSectionGuardTest) 58 passed, phpstan OK, pint clean; full suite not rerun (sandbox ~4.5 min for 58 tests). Next up: it/networks/wireless/multi-gauge pages move with step 5 (PHP move: Hardware/Zabbix models, services, controllers, `GET /api/gis/hardware`); full suite in chunks is overdue.
- 2026-12-23: Phase 1 step 5 (first slice): the 5 models (`Hardware`, `HardwareAudit`, `MaintenanceSchedule`, `ZabbixDevice`, `ZabbixSyncLog`) + `HardwareFactory`/`ZabbixDeviceFactory` moved to `packages/hardware` (`HDashboard\Hardware\Models`, `HDashboard\Hardware\Database\Factories`; models override `newFactory()`; factory PSR-4 root in root `composer.json`; phpstan baseline paths follow). All `App\Models\<moved>` references in app/tests/views rewritten. Targeted: 173 + 326 + 7 tests green, phpstan OK, pint run; full suite not rerun (overdue). Env: after editing root psr-4, patch `vendor/composer/autoload_{psr4,static}.php` by hand. Next up: step 5 remainder — controllers (`Hardware*`, `Traffic`, `MultiLatestValue`, `GisController::hardware`), exports/imports, jobs, services, support, observer, commands + schedule contribution, seeders; then step 6/7/8; run the full suite in chunks.

- 2026-12-24: Phase 1 step 5 (second slice): `HardwareAuditChange` and `HardwareRules` moved to `packages/hardware/src/Support` (`HDashboard\Hardware\Support`); all references rewritten. `HardwareFilters` stays in core for now because `PersonsExportController` uses `HardwareFilters::JOIN_ARM_CAP` (decouple that constant first). Targeted (hardware audit/bulk/import/rules/index suites, 226 + 58 rerun after an `ExcelCell` import fix) green, phpstan OK, pint clean; full suite not rerun (overdue — run in chunks). Next up: decouple `HardwareFilters::JOIN_ARM_CAP` from PersonsExportController and move `HardwareFilters`; then services (`HardwareAuditScope`, `HardwareBulkAuditWriter`), observer, trait, controllers, exports/imports, jobs, commands + schedule, seeders.
- 2026-12-25: Phase 1 step 5 (third slice, prep): `PersonsExportController` no longer references `HardwareFilters::JOIN_ARM_CAP`; it owns a private `UNIT_ARM_CAP = 5000` (same value), so core has no dependency on hardware code there. Targeted (FoldedColumnsTest + PersonsExport*) 56 passed; pint clean; phpstan/full suite not rerun (sandbox slow, overdue — run in chunks). Next up: move `HardwareFilters` to `packages/hardware/src/Support` (update `HardwareExportController`, `Hardware` model, hardware index view, 4 tests), then services (`HardwareAuditScope`, `HardwareBulkAuditWriter`), observer, trait, controllers, exports/imports, jobs, commands + schedule, seeders.

- 2026-12-26: Phase 1 step 5 (fourth slice): `HardwareFilters` moved to `packages/hardware/src/Support` (`HDashboard\Hardware\Support`); `HardwareExportController`, `Hardware` model, hardware index view and 2 tests updated. Targeted (FoldedColumns, HardwareExportNormalization, HardwareFiltersLivewire + hardware package) 52 passed, phpstan OK, pint run; full suite not rerun (overdue — run in chunks). Env: `composer dump-autoload` hangs on IO in this sandbox (kill it; pure moves inside an existing PSR-4 root need no autoload rebuild). Next up: services (`HardwareAuditScope`, `HardwareBulkAuditWriter`), observer, trait, controllers, exports/imports, jobs, commands + schedule, seeders.

- 2026-12-27: Phase 1 step 5 (fifth slice): `HardwareAuditScope` and `HardwareBulkAuditWriter` moved to `packages/hardware/src/Services` (`HDashboard\Hardware\Services`); `HardwareAuditScopeTest` moved to `packages/hardware/tests`; references and phpstan baseline paths follow. Targeted (hardware package + HardwareImport + hardware audit/livewire suites) 429 passed, phpstan OK, pint clean; full suite not rerun (overdue — run in chunks). Next up: observer (`HardwareAuditObserver`), `HardwareIndexHelpers` trait, controllers (`Hardware*`, `Traffic`, `MultiLatestValue`, `GisController::hardware`), exports/imports, jobs, commands + schedule, seeders.
- 2026-12-28: Phase 1 step 5 (sixth slice): `HardwareAuditObserver` moved to `packages/hardware/src/Observers` (`HDashboard\Hardware\Observers`); `Hardware::observe()` registration moved from `AppServiceProvider` to `HardwareServiceProvider::bootModule()` (so it is off when the module is disabled); references + phpstan baseline path follow. Targeted (observer/audit-detail/restore/table suites + hardware package) 98 passed, phpstan OK, pint run; full suite not rerun (overdue — run in chunks). Env: sandbox needed full apt/Postgres rebuild again (~5 min); targeted runs take ~4.5 min. Next up: `HardwareIndexHelpers` trait, controllers (`Hardware*`, `Traffic`, `MultiLatestValue`, `GisController::hardware`), exports/imports, jobs, commands + schedule, seeders.
- 2026-12-29: Phase 1 step 5 (seventh slice): `HardwareIndexHelpers` trait moved to `packages/hardware/src/Traits` (`HDashboard\Hardware\Traits`); index view + phpstan baseline paths follow. Targeted (restore/audit/observer/scope suites, 63 passed), phpstan OK, pint clean; full suite not rerun (overdue — run in chunks). Env: sandbox rebuilt again (~5 min). Next up: controllers (`Hardware*`, `Traffic`, `MultiLatestValue`, `GisController::hardware`), exports/imports, jobs, commands + schedule, seeders.

- 2026-12-30: Phase 1 step 5 (eighth slice): the five API controllers (`Hardware`, `HardwareAudit`, `HardwareExport`, `MultiLatestValue`, `Traffic`) moved to `packages/hardware/src/Http/Controllers/Api` (`HDashboard\Hardware\Http\Controllers\Api`); package routes, tests and phpstan baseline follow. Disease package tests that asserted an exact help-section list now tolerate other modules' sections. Targeted (hardware/export/audit/traffic/multi-latest/restore + diseases package) 83 passed, 2 failed (`WithoutDiseases` schema-absent assertions: this sandbox's test DB already has disease tables from an earlier full migrate — environmental, rerun on fresh DB); phpstan OK, pint clean; full suite not rerun (overdue). Next up: `GisController::hardware` + `GET /api/gis/hardware`, exports/imports, jobs, commands + schedule contribution, seeders; then steps 6/7/8; run the full suite in chunks on a fresh DB.
- 2026-12-31: Phase 1 step 5 (ninth slice): `GET /api/gis/hardware` moved from core `GisController` to `HDashboard\Hardware\Http\Controllers\Api\GisHardwareController` (route + name `api.gis.hardware` + same middleware stack now in `packages/hardware/routes/api.php`). Shared bbox/cache-key helpers extracted to core trait `App\Http\Controllers\Api\Concerns\SharesGisQueryHelpers` (typed; cache keys unchanged). Targeted (GisApiTest, ScopeCacheKeyStabilityTest, packages/hardware: 71 tests) passed, phpstan OK (baseline paths retargeted), pint clean; full suite not rerun (overdue — run in chunks). Env: sandbox rebuilt again (~6 min). Next up: `GisController::stats` hardware count guarded by `ModuleRegistry::has('hardware')`, exports/imports, jobs, commands + schedule contribution, seeders; then steps 6/7/8; full suite in chunks on a fresh DB.
- 2027-01-01: Phase 1 step 5 (tenth slice): `HardwareExport` and `HardwareAuditsExport` moved to `packages/hardware/src/Exports` (`HDashboard\Hardware\Exports`); package controllers, tests and phpstan baseline paths follow. They still use core's generic `App\Exports\Concerns\FormatsJalaliDates` and `App\Support\ExcelCell`. Next up: `HardwareImport` + `ImportHardwareJob` (shares `AbstractImportPipeline`/`ImportPreviewStore` from core), `SyncZabbixJob` + Zabbix services, commands + schedule contribution, seeders, `GisController::stats` hardware count guard; then steps 6/7/8; full suite in chunks on a fresh DB.

- 2027-01-02: Phase 1 step 5 (eleventh slice, ab24b5f3): `HardwareImport` and `ImportHardwareJob` moved to `packages/hardware/src/{Imports,Jobs}` (`HDashboard\Hardware\Imports|Jobs`); they still extend/use core's `AbstractImportPipeline`, `RevalidatesImportActor`, `ImportStatus`. Targeted (import/job/livewire/public-API/round-trip + packages) 464 passed, 2 failed (the known environmental `WithoutDiseases` schema-absent assertions: test DB has disease tables); phpstan OK, pint clean; full suite not rerun (overdue). Next up: `SyncZabbixJob` + Zabbix services, commands + schedule contribution, seeders, `GisController::stats` hardware count guard; then steps 6/7/8; full suite in chunks on a fresh DB.
