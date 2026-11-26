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
and rebooting the application (see `tests/Feature/Modules/*`).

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
### Phase 2 — tickets + todos (D2), maps (D4), reports. HR stays core (D1).
### Phase 3 — cleanup: contributor registries (D12), root `app/` = core glue only, docs (`docs/agents/*`, install guide: composing a deployment).

## STOP conditions (from the issue — still binding)
- Livewire single-file components cannot be discovered from a package path without a framework workaround.
- The diseases move requires changing core *behavior* (not just registering from the package).
- An open decision blocks Phase 0 and needs the owner.
- A step's verification fails twice after a reasonable fix attempt.

## Environment notes for follow-up runs
- PHP 8.4 + PostgreSQL 17 + PostGIS 3 (local apt); test DB `h_dashboard_test`, role `h_dashboard`.
  `.env.testing` gets a local APP_KEY from `composer test` — it is `skip-worktree` locally, never commit it.
- Full suite is ~8–10 min serial: run `composer test` in the background and poll the log.
- E2E/Playwright not run in this environment (no browser stack); CI is the authority for E2E 343/0 + CSP.

## PROGRESS

| Step | Status | Commit |
|---|---|---|
| Plan + decisions + drift check | done | (this commit) |
| 0a.1 core skeleton + ModuleRegistry | todo | |
| 0a.2 path repos, phpstan/phpunit paths | todo | |
| 0a.3 TableRegistry composition | todo | |
| 0a.4 config/modules.php gate | todo | |
| 0a.5 diseases skeleton | todo | |
| 0a.6 without-diseases registry tests | todo | |
| 0b.7–11 diseases move | todo | |
| Phase 1 / 2 / 3 | todo | |

Baseline suite at `f5b0a12` (this environment, PHP 8.4.28): _pending_.

## Next up
1. Finish Phase 0a steps 1–6.
