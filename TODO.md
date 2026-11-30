# Strategie modernizace a rozvoje CRM

## Současný stav a hlavní zjištění

Aplikace plní svou byznysovou roli, ale vykazuje vysoký technický dluh:
- **Bezpečnost:** SQL Injection (`owners_detail.php`, `ajax_municipalities.php`, `Section.php`, `Database.php`), Stored/Reflected/DOM XSS (`owners_detail.php`, `admin_dashboard_main.php`, `Section.php`, `app.js`), chybějící autentizace/RBAC a CSRF ochrana, destrukční mazání přes `GET` (IDOR), zapnuté `display_errors = On`, riziko CSV injection.
- **Výkon a DB (500k vlastníků, 800k parcel, 1,2M vztahů):** chybějící indexy (zejména `ownerships(owner_id)`), chybějící cizí klíče a vypnutý strict `sql_mode`, výrazné N+1 dotazy ve výpisech (100+ dotazů na stránku), neindexovatelné řazení `ORDER BY concat(...)`, synchronní `INSERT` do `access_log` u každého requestu, načítání až 20 000 řádků exportu do paměti a runtime minifikace CSS/JS (`Minify.php`).
- **Architektura a provoz:** procedurální monolit s globálním `$db`, bez PSR-4 autoloadingu, DI a testů; God class `Section.php` míchající HTTP, SQL i HTML; lokální stav na disku (`logs/`, `reports/`, souborové sessions) bránící horizontálnímu škálování.

**Zvolená strategie:** místo rizikového „Big Bang“ přepisu zvolit **evoluční modernizaci (Strangler Fig pattern)** ve čtyřech fázích bez zastavení rozvoje a bez výpadků provozu.

---

## Fáze 1: Stabilizace, bezpečnost a výkon

- [ ] **Oprava kritických zranitelností (P0):** parametrizace všech SQL dotazů (`PDO::ATTR_EMULATE_PREPARES => false`), náhrada `addslashes()`, escapování všech výstupů proti XSS (`h()`, `textContent`), zavedení CSRF tokenů, převod mazání poznámek na `POST`/`DELETE` s kontrolou vazby na vlastníka, vypnutí `display_errors` v produkci, sanitizace CSV exportu.
- [ ] **Autentizace a autorizace:** napojení na firemní SSO / OIDC a zavedení RBAC (operátor, analytik, admin) namísto statického `APP_USER`.
- [ ] **Databáze a výkon:**
  - Zavést verzované DB migrace (Doctrine Migrations / Phinx).
  - Doplnit chybějící indexy (`ownerships(owner_id)`, `owners(municipality_id, last_name, ico, duedate)`, `municipalities(name)`), cizí klíče a strict `sql_mode` (odstranění `'0000-00-00'`).
  - Odstranit N+1 dotazy ve výpisech (JOINy / batch dotazy `WHERE id IN (...)`), opravit řazení bez `concat(...)` a přesunout `access_log` mimo synchronní request.
- [ ] **Sjednocení PHP runtime:** opustit EOL PHP 7.4, sjednotit na aktuální PHP 8.3/8.4+ a automatizovat opravy deprecated volání (např. `strftime()`) pomocí **Rectoru**.

---

## Fáze 2: Kvalita kódu, testování a CI/CD automatizace

- [ ] **Coding quality & standardy:**
  - Zavést PSR-4 autoloading přes Composer a `declare(strict_types=1)`.
  - Nasadit **PHP-CS-Fixer** (PER-CS / PSR-12) a **PHPStan** (baseline pro legacy kód, veškerý nový a upravovaný kód povinně na level 8+ s postupným odbouráváním baseline).
- [ ] **Testovací pyramida:**
  - **Charakterizační a integrační testy (PHPUnit + testovací MariaDB):** zafixování klíčového chování před refaktoringem (výpočty podílů, filtry, export).
  - **Unit testy:** izolovaná doménová logika (validace IČO/PSČ, výpočty výměr, formátování, servisní vrstva).
  - **Akceptační / E2E testy (Playwright):** hlavní obchodní scénáře (hledání, detail, editace vlastníka, poznámky, CSV export).
- [ ] **CI/CD pipeline (GitHub Actions / GitLab CI):**
  - Na každý PR: lint, `php-cs-fixer --dry-run`, `phpstan`, `composer audit`, unit + integrační testy a build Docker image.
  - Automatický deploy na staging + E2E testy a řízený release na produkci.

---

## Fáze 3: Architektura (SOLID) a oddělení FE a BE

- [ ] **Moderní framework (Strangler Fig):** postupně obalit aplikaci standardním frameworkem (**Symfony** nebo **Laravel**) a migrovat moduly po jednom bez narušení provozu.
- [ ] **Refaktoring dle principů SOLID:**
  - **SRP:** rozdělit God class `Section` a procedurální skripty na vrstvy (Controllery, DTO/validace, Use Cases / služby, Repozitáře, prezentační vrstva).
  - **OCP & ISP:** definovat úzká rozhraní pro filtry, exportéry a reporty bez úprav centrálních `switch` bloků.
  - **DIP & LSP:** odstranit globální `$db` a přímé čtení `$_GET`/`$_POST`/`$_SESSION`; závislosti injektovat přes DI kontejner proti rozhraním.
- [ ] **Rozdělení BE a FE:**
  - **Backend (API-first):** verzované REST API (`/api/v1/`) s OpenAPI specifikací; těžké operace (CSV exporty 20k+ záznamů, noční reporty, uploady) přesunout do asynchronní fronty (Redis / RabbitMQ + worker).
  - **Frontend (SPA):** postupná migrace UI do **TypeScript + React/Vue** s typy generovanými z OpenAPI a buildem přes **Vite** (náhrada za neefektivní runtime `Minify.php` + HTTP cache statických assetů).

---

## Fáze 4: Cloud, Kubernetes, Zero-Downtime Deployment a Observability

- [ ] **Bezstavová aplikace (12-Factor App):**
  - PHP sessions přesunout do **Redisu**.
  - Reporty a exporty ukládat do objektového úložiště (**S3 / Azure Blob / GCS**) namísto lokálního `reports/`.
  - Strukturované JSON logy směřovat na `stdout`/`stderr` namísto `logs/`.
  - Noční report (`nightly_report.php`) provozovat jako idempotentní **Kubernetes CronJob** s retry politikou.
- [ ] **Cloud / Kubernetes a databáze:**
  - Multi-stage produkční Docker image (PHP-FPM + Nginx, OPcache, bez dev závislostí).
  - Nasazení do **Managed Kubernetes (EKS / AKS / GKE)** (případně pro menší tým managed PaaS typu AWS ECS / Cloud Run).
  - **Managed MariaDB** (RDS / Cloud SQL) s automatickými zálohami, PITR a **read-replikou** pro reporting a exporty.
- [ ] **Zero-Downtime Deployment:**
  - **Rolling Update** (případně Blue/Green / Canary) s `readiness` a `liveness` probes (`/healthz`, `/readyz`) a `preStop` hookem pro graceful shutdown.
  - Změny DB schématu přes vzor **Expand–Migrate–Contract** (zpětná kompatibilita při souběhu staré a nové verze).
- [ ] **Observability:** centrální logování (Loki / ELK), metriky a dashboardy (Prometheus + Grafana), sledování chyb a APM (**Sentry** + **OpenTelemetry**) a alerting.
