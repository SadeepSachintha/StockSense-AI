# StockSense AI - Predictive Inventory & Demand Forecasting SaaS

StockSense AI is a predictive inventory software designed for local retailers, regional distributors, and agricultural commodity traders to optimize working capital and minimize stockouts using machine learning forecasting.

---

## 1. High-Level Product Architecture

The system features a hybrid multi-tenant structure split into three primary layers:
- **SaaS Core & Tenant Layer:** Centralized Laravel 12 application handling user billing, vendor access control, notifications, and telemetry views.
- **Inference & Orchestration Layer:** Python FastAPI predictor service running LightGBM models inside Docker containers, triggered by Apache Airflow DAGs.
- **Data & Storage Lake:** PostgreSQL + TimescaleDB for transactional/relational records, Redis for task queue worker systems, and MinIO for tenant-isolated sales file uploads.

---

## 2. Directory Structure

```bash
├── prototype/              # Interactive Client Dashboard prototype (HTML/CSS/Vue)
├── app/                    # Laravel application backend models and logic
├── config/                 # Laravel system configuration files
├── database/               # Database seeders and migrations
│   └── migrations/         # Relational schemas & TimescaleDB hypertables
├── docker-compose.yml      # Local service orchestration configuration
└── README.md               # Main project documentation
```

---

## 3. Development Timeline & Phases (1 &rarr; 2 &rarr; 3 &rarr; 4 &rarr; 5)

```mermaid
graph TD
    Phase1[Phase 1: Interactive Prototype] --> Phase2[Phase 2: SaaS Core & Schemas]
    Phase2 --> Phase3[Phase 3: Multi-Tenancy & FastAPI]
    Phase3 --> Phase4[Phase 4: Laravel-FastAPI HTTP Integration]
    Phase4 --> Phase5[Phase 5: Airflow ETL Ingestion]
    
    style Phase1 fill:#8b5cf6,stroke:#a78bfa,stroke-width:2px,color:#fff
    style Phase2 fill:#10b981,stroke:#34d399,stroke-width:2px,color:#fff
    style Phase3 fill:#3b82f6,stroke:#60a5fa,stroke-width:2px,color:#fff
    style Phase4 fill:#ec4899,stroke:#f472b6,stroke-width:2px,color:#fff
    style Phase5 fill:#14b8a6,stroke:#2dd4bf,stroke-width:2px,color:#fff
```

### Phase 1: Client Dashboard Prototype [Completed]
A high-fidelity frontend representation to showcase predictive charts, alerts, and model observabilities.
* **Location:** [prototype/index.html](file:///d:/xampp/htdocs/StockSense%20AI/prototype/index.html)
* **Features:** Price Elasticity scenario slider, simulated POS csv uploader, WhatsApp alert trigger, and mock Airflow retraining log console.

### Phase 2: SaaS Core & Database Provisioning [Completed]
Setting up the relational database structures and container environments for local dev.
* **Codebase:** Laravel 12 project setup.
* **Local Services:** Configured in [docker-compose.yml](file:///d:/xampp/htdocs/StockSense%20AI/docker-compose.yml) (PostgreSQL + TimescaleDB, Redis, and MinIO S3).
* **Migrations:** 
  - `tenants` & `suppliers` tables.
  - `products` (holding safety stocks, prices, lead times, and ML coefficients).
  - `pos_transactions` (converted into a partitioned **TimescaleDB hypertable** using pgsql driver hooks).

### Phase 3: Laravel Multi-Tenancy & FastAPI Predictor [Completed]
Initializing tenant database scopes and machine learning prediction engines.
* **Laravel Scoping:** Intercepts tenant headers (`X-Tenant-ID`) via [ResolveTenantContext](file:///d:/xampp/htdocs/StockSense%20AI/app/Http/Middleware/ResolveTenantContext.php) middleware and binds the active tenant context. Applies automatic global query filtering (`where tenant_id = X`) via the [BelongsToTenant](file:///d:/xampp/htdocs/StockSense%20AI/app/Models/Traits/BelongsToTenant.php) trait on model queries.
* **Python microservice:** Initialized virtual environment in [ml-service/](file:///d:/xampp/htdocs/StockSense%20AI/ml-service/). Coded [main.py](file:///d:/xampp/htdocs/StockSense%20AI/ml-service/main.py) with schemas and a predictive endpoint `/predict` POST that trains a `lightgbm.LGBMRegressor` on-the-fly and generates recursive forecasts and safety stocks.
* **Unit Tests:** `MultiTenantScopeTest` passing successfully.

### Phase 4: Laravel-FastAPI HTTP Integration [Completed]
Connecting the SaaS backend controllers directly with the ML forecasting microservice.
* **Controllers:** Implemented [ProductForecastController](file:///d:/xampp/htdocs/StockSense%20AI/app/Http/Controllers/ProductForecastController.php) (aggregates sales history and query connectors) and [POSIngestController](file:///d:/xampp/htdocs/StockSense%20AI/app/Http/Controllers/POSIngestController.php) (records transaction streams and evaluates safety limits).
* **API Endpoints:** Set up under [api.php](file:///d:/xampp/htdocs/StockSense%20AI/routes/api.php) (`GET /api/products`, `GET /api/products/{id}/forecast`, `POST /api/products/ingest`).
* **Integration Tests:** `ForecastIntegrationTest` mock HTTP responses validated successfully.

### Phase 5: Data Lake Ingestion & Airflow ETL [Completed]
Nightly data engineering pipelines and model retrain loops.
* **Orchestration:** Implemented [retrain_models_dag.py](file:///d:/xampp/htdocs/StockSense%20AI/airflow/dags/retrain_models_dag.py) using modern task decorator APIs. Coordinates POS extraction from S3, data quality validation checks via Great Expectations, Snappy-compressed Parquet compactions in MinIO, feature engineering (lags & elasticity), LightGBM model fits (Optuna), MLflow registries, and drift check loops.
* **Validation:** Verified via python compiler module with 0 compile errors.

---

## 4. Local Setup Instructions

### Step 1: Open the Frontend Prototype
Launch the prototype dashboard in any browser. Double-click the file or navigate to:
```text
file:///d:/xampp/htdocs/StockSense AI/prototype/index.html
```

### Step 2: Spin Up Infrastructure Services (Docker)
Start Docker Desktop on your system, set the required credentials in your shell or `.env` (`POSTGRES_PASSWORD`, `REDIS_PASSWORD`, `MINIO_ROOT_USER`, `MINIO_ROOT_PASSWORD`), and run:
```bash
docker compose up -d
```
This binds PostgreSQL (`127.0.0.1:5432`), password-protected Redis (`127.0.0.1:6379`), and MinIO (`127.0.0.1:9000` / console `127.0.0.1:9001`) strictly to loopback.

### Step 3: Run Database Migrations & Tests
Verify Composer dependencies, configure environment variables (including `SAAS_ADMIN_PASSWORD_HASH` for `/saas-admin/login`), run migrations, and execute the feature & security test suites:
```bash
# Setup backend dependencies
composer install

# Copy environment template & generate keys (if needed)
cp .env.example .env
php artisan key:generate

# Generate a bcrypt hash for SAAS_ADMIN_PASSWORD_HASH in .env
php -r "echo password_hash('change-me-strong-password', PASSWORD_BCRYPT) . PHP_EOL;"

# Build database schemas (and optionally seed local demo data)
php artisan migrate
php artisan db:seed

# Run full test suite (including multi-tenancy and security hardening tests)
php artisan test
```

### Step 4: Run the FastAPI Prediction Engine
Start the Python uvicorn server:
```bash
# Navigate to the microservice and start the predictor engine
cd ml-service
.venv\Scripts\python.exe main.py
```
The forecaster will start running at `http://127.0.0.1:8000`. You can query the POST endpoint `/predict` with SKU sales histories to generate live LightGBM models.

---

## 5. Decoupled Cloud Deployment (Render + Neon.tech)

If you are hosting the production or staging instances on Render and Neon:

### Step A: Setup Neon PostgreSQL Database
1. Create a free PostgreSQL database cluster on [Neon.tech](https://neon.tech).
2. Copy the Connection String (URI format).
3. Select your Laravel app environment variables and update:
   ```text
   DB_CONNECTION=pgsql
   DB_HOST=ep-example-1234.us-east-2.aws.neon.tech
   DB_PORT=5432
   DB_DATABASE=neondb
   DB_USERNAME=your_username
   DB_PASSWORD=your_password
   # Ensure SSL mode is enabled (required by Neon)
   DB_SSLMODE=require
   ```
*(Note: Since free Neon database clusters do not have the TimescaleDB extension enabled, the migrations will automatically log a warning and fall back to standard PostgreSQL relational tables without crashing).*

### Step B: Deploy FastAPI Predictor to Render
1. Create a new **Web Service** on [Render](https://render.com) connected to your GitHub repository.
2. Set the **Root Directory** to `ml-service`.
3. Set the **Runtime** to `Python 3`.
4. Set the **Build Command** to:
   ```bash
   pip install -r requirements.txt
   ```
5. Set the **Start Command** to:
   ```bash
   uvicorn main:app --host 0.0.0.0 --port $PORT
   ```
6. Render will assign a public URL, e.g., `https://stocksense-ml.onrender.com`.

### Step C: Deploy Laravel SaaS to Render
1. Create another **Web Service on Render** for the root folder of the project.
2. Select the **PHP** or **Docker** runtime.
3. Configure the environment variables to point to your Neon Database host.
4. Set the required service and security environment variables:
   ```text
   FORECAST_SERVICE_URL=https://stocksense-ml.onrender.com
   FORECAST_SERVICE_API_KEY=your-shared-internal-secret
   CORS_ALLOWED_ORIGINS=https://your-laravel-domain.onrender.com
   SESSION_ENCRYPT=true
   SESSION_SECURE_COOKIE=true
   SAAS_ADMIN_USERNAME=admin
   SAAS_ADMIN_PASSWORD_HASH=$2y$12$... # bcrypt hash
   # Optional M2M API tokens (leave blank if unused)
   STOCKSENSE_API_TOKEN=
   STOCKSENSE_ADMIN_API_TOKEN=
   ```
   *(Configure the matching `FORECAST_SERVICE_API_KEY` on the Render FastAPI service as well.)*
5. Run remote console migrations:
   ```bash
   php artisan migrate --force
   ```

---

## 6. Live Production Dashboard Integration

In the production cloud instance, the default Laravel welcome screen has been replaced with the **Live StockSense AI SaaS Dashboard**:
* **Authenticated Portal Access:** Store operators sign in at `/login` (scoped by `tenant_id`, username, and password), and platform administrators sign in at `/saas-admin/login` using the configured bcrypt hash (`SAAS_ADMIN_PASSWORD_HASH`). Query-string tenant switching (`/?tenant_id=...`) is disabled for security.
* **Production Migrations:** The container runs `php artisan migrate --force` on boot without auto-seeding demo credentials into production databases.
* **Live Cloud Interactivity:**
  * `GET /api/tenant/settings` returns active tenant metadata (`tax_rate`, `subscription_tier`, `status`) derived from the authenticated session context.
  * `GET /api/products` retrieves stock levels directly from the Neon database, strictly scoped to the authenticated tenant.
  * `GET /api/products/{id}/forecast` dispatches live inputs to the FastAPI regressor (authenticated via `X-Internal-API-Key`) to map forecasting matrices and recalculate safety margins.
  * **POS Checkout Terminal:** Exposes a full transactional cash register tab in the sidebar navigation. Cashiers can browse products, manage a cart with real-time tax/total adjustments, and checkout to write live transaction records and deduct inventory atomically.
  * **POS Ingestion Simulation:** Clicking the CSV uploader fires an authenticated, CSRF-protected `POST /api/products/ingest` request, writing sales transactions to PostgreSQL in real-time and raising stockout alerts if safety thresholds are violated.
  * **Tenant CRUD Administration:** Exposes a SaaS-admin-only RESTful API (`/api/tenants` and `/api/tenants/{id}/users`) to list, register, view, update, or terminate customer tenant subscription profiles (free, basic, premium) and operator accounts.

---

## 7. Industry Standards & Design Patterns Followed

StockSense AI is built around modern software engineering, data, and ML engineering standards:
* **Multi-Tenant Logical Isolation:** Restricts data access strictly to authenticated tenants via global Eloquent scopes (`TenantScope`) and traits, preventing cross-tenant data leaks.
* **Time-Series Database Optimization:** Configures `pos_transactions` as a partitioned TimescaleDB hypertable for optimized time-series calculations.
* **Separation of Concerns (Microservices):** Decouples inventory management (Laravel 12) from mathematical forecast prediction calculations (Python FastAPI).
* **Enterprise MLOps Orchestration:** Runs automated Apache Airflow retraining loops incorporating Great Expectations (schema check), Parquet file compaction, MLflow tracking, and drift observables.
* **Protocol-Agnostic Assets:** Employs relative URL path bindings for static CSS and JS modules to bypass Mixed Content blocks behind reverse proxies.

---

## 8. Advanced Platform Upgrades

Recently, StockSense AI underwent six core enterprise production upgrades:

### A. POS Offline Resiliency, Discounts & Print Receipts
- **Cart-Level Discount Engine:** Supports applying order discounts as either a percentage (`%`) or a fixed monetary value (`LKR`). Net subtotal deductions dynamically adjust the sales tax calculation and grand totals in real-time.
- **POS Terminal Clear Cart Option:** Added a **Clear Cart** button next to the itemized count inside the checkout card header. Cashiers can empty all items in the active cart with a single click after confirming the operation, accompanied by custom trash wave audio feedback.
- **Client-Side Storage Caching:** Integrated connection monitoring (`navigator.onLine`). If network connectivity drops, POS checkouts are cached in `localStorage` and automatically synchronized to the cloud on recovery.
- **Synthesized Audio Engine:** Built a Web Audio API sound generator playing high-fidelity cashier beeps for successful scans, buzzer alerts for offline/connection errors, and low-frequency triangle wave sweeps for clearing checkout lists.
- **Sri Lankan Rupee (LKR) Currency Localization:** Replaced all USD ($) currency formats with Sri Lankan Rupees (LKR) throughout the application, including working capital stats, price simulations, invoices, and printable receipts.
- **Printer-Friendly Receipts (`@media print`):** Flat CSS page resets block height constraints to render clean thermal cash receipts in print preview.

### B. Smart SKU Suggestions & Autocomplete
- **Real-Time SKU Lookup:** Displays a suggestions list matching SKU codes or names as user types in the POS search bar.
- **Zero-State Fallback:** Clicking the empty input displays the top 5 in-stock products for rapid selection.
- **Keyboard-Only Terminal Navigation:** Managers can navigate selections with arrow keys and hit `Enter` to checkout entirely mouse-free.

### C. SaaS Admin Control Panel Separation & Auth Portals
- **Dedicated Route Isolation:** Moved tenant registration, subscription levels, and context switcher database scopes out of cashier layouts into a secure `/saas-admin` URL route.
- **Authentication Redirection Gates:** Configured standalone, premium login screens at `/login` (multi-tenant cashier login) and `/saas-admin/login` (admin access console). Checks tenant and administrator states inside database tables and Laravel session contexts.
- **Bilateral Workspace & Logout Links:** Placed side-by-side SaaS Admin, Cashier, and Logout session termination links in the sidebars of both dashboards.

### D. Multi-Model Forecast Overlays & Drift Autorecovery
- **Algorithm Comparison Graph:** Plots LightGBM, Prophet (seasonal Fourier), and LSTM (deep learning recurrent) forecasting lines on Chart.js simultaneously. The selected active model is highlighted bold while overlay models display transparently.
- **MLOps Drift Autorecovery Panel:** Allows setting a drift tolerance threshold. If simulated model drift exceeds this limit, the system automatically triggers the retrain DAG, streams logs, and reduces drift back to a 0.8% baseline.

### E. Interactive Product Catalog, CSV Imports & Batch List Management
- **Add Product UI Modal:** Added a popup form to add new products/SKUs to the catalog directly from the POS interface. Supports tab-switching between a Single SKU Form and an interactive Batch List Table.
- **Dynamic Supplier Registry:** Replaced hardcoded supplier names with a dynamic database query loop. Built a nested sub-modal inside the catalog management overlay to register new supplier contact details (Name, Email, Phone, Alert Channel) on the fly and immediately select them.
- **Autocomplete Smart Suggestions:** Integrated standard HTML5 `<datalist>` autocomplete suggestion triggers on product name inputs. Auto-filters matched suggestions without viewport clipping constraints inside tables, letting users pre-fill category, recommended SKU code, pricing, and thresholds in a single click.
- **Catalog Add Upsert Stock Replenishment:** Configured backend catalog creation to act as an **upsert** operation. If a user adds or batch-imports a SKU that already exists under their tenant store, the system increments the database stock count (`current_stock`) by the submitted amount and updates product metadata (prices, safety stock levels, lead times) instead of throwing unique SKU validation errors.
- **Bulk CSV Parser & Template Downloader:** Integrates a client-side CSV template downloader and a FileReader-based file parser. Users can download a spreadsheet template, fill it with store items, and upload it to pre-fill the batch table instantly.
- **Batch Row Controls:** Allows cashiers to click **`Add Product Row`** to add infinite SKU configurations in a spreadsheet-like grid and delete rows with inline trash icons.
- **Transactional RESTful API:** Programmed a secure backend POST handler under `/api/products` mapping to [ProductForecastController.php](file:///d:/xampp/htdocs/StockSense%20AI/app/Http/Controllers/ProductForecastController.php) to seed single items or lists. Wrapped list creation in a database transaction (`DB::beginTransaction()`) to guarantee atomic entries.
- **Persistent REST Restocking Simulation:** Wired the simulated supplier restock confirmation callback in the Restock Center to issue a `PUT /api/products/{id}/replenish` request. Persists the reordered units directly to the database so stock levels remain replenished upon page refresh.

### F. SaaS Customer Configurable VAT / Tax Settings
- **Dynamic Tenant VAT Columns:** Added a customizable `tax_rate` attribute (defaulting to 8%) to all registered business tenant stores inside the Neon PostgreSQL database.
- **Administrative Tax Controls:** Allows SaaS operators to adjust each customer store's VAT rate inline in the Accounts table or during provisioning.
- **Active Session Scoped Calculations:** The cashier terminal dynamically reads and applies the store's tax rates on checkouts and outputs correct percentages in printable invoices.
- **Cross-Tab Settings Synchronization:** Implemented native HTML5 local storage synchronization event listeners across tabs. Setting updates (such as changing the VAT/tax rate to 0%) or switching context scopes in the SaaS Admin console immediately broadcasts and forces dynamic settings reloading on any open Cashier terminal instances in real-time.

### G. POS Cash Register Shift Reconciliation & Payment Options
- **Register Shift Gate:** Cashiers are blocked from POS operations until they open a register shift by entering a starting cash float (e.g. LKR 5,000). Lockout is dynamically synced across multiple terminal instances.
- **Shift Reconciliation Audit Reports:** Cashiers can open the Active Register Shift report showing transaction cash, card, and QR split sales. To close the shift, they input the counted cash balance to calculate drawer discrepancy (shortage/overage) and print the audit summary report.
- **Multi-Payment Checkout Selector:** Supports billing cash checkouts, credit cards, or mobile QR codes. Cash payment selection features a live cash-tendered/change-due calculator.

### H. POS Printable Barcode Sticker Generator
- **Offline Code39 Encoder:** Custom Vector SVG barcode renderer implemented in pure client-side Javascript. Draws clean vector lines matching alphanumeric SKU values without requiring external scripts or API queries.
- **Dynamic Sticker Layout Configurations:** Cashiers can generate barcodes directly from product cards. Supports switching formats between printing a single product label or printing a full sheet of 30 barcode stickers (aligned 3-across, 10-down on standard A4 template paper).

### I. Product Performance Analytics & Promotions
- **Gross Profit Margin & Cost Base Tracking:** Added a customizable `cost_price` (wholesale cost) attribute to catalog items to accurately monitor gross margins and calculate COGS dynamically.
- **Dynamic Retail Analytics KPIs:** Summarizes total sales revenue, net profit margins, average profit percentage, and annualized inventory turnover ratios.
- **Top Performing SKUs & Progress Tracking:** Visualizes top products ranked by sales turnover with dynamic visual progress percentage charts.
- **Slow-Moving Inventory Markdown Engine:** Detects low velocity inventory and exposes action items to instantly apply promotional 10%, 15%, or 20% markdowns directly to the POS catalog to stimulate stock velocity.

### J. Supplier Purchase Order Alert Dispatcher & Stock Receipt
- **Supplier Notification Alerts:** Integrates automated Purchase Order customizers pre-filled with dynamic product variables (reorder quantities, wholesale pricing, lead times, contact names) mapped to the supplier's preferred communication alert channels (Email sandbox vs WhatsApp Cloud API).
- **Simulated Communication Logs:** Automatically writes PO logs and dispatches orders via simulated channels, outputting transaction summaries directly inside Laravel log targets.
- **Purchase Orders Audit Trail:** Integrates an interactive PO grid tracking outgoing orders, pending states, and timestamps.
- **Incremental Warehouse Receipts:** Cashiers/managers can check-in pending supplier deliveries with a single click. Marking a PO as "Stock Received" automatically increments product inventory counts in the database and updates catalog values in real-time.

### K. Interactive Safety Stock Statistical Calculator
- **Standard Buffer Formula:** Implemented dynamic calculations based on standard operations theory: `Z * std_dev * sqrt(lead_time_days)`.
- **Target Service Levels:** Supports selecting target fulfillment rates (90% service level Z=1.28 up to 99% critical defense Z=2.33).
- **Auto-Calculated Demand Volatility:** Evaluates daily sales transactions over the past 30 days to compute standard deviation automatically.
- **Supply Chain Volatility Simulator:** Exposes a manual slider override to simulate standard deviation variations, with a quick reset.
- **Database Writeback Integration:** A single click writes the calculated safety stock threshold back to the database in real-time, immediately updating restocking dashboard metrics.

### L. Cashier Views Redesign, Sidebar Navigation & Gating
- **Role-Based Tab Access Isolation:** Restructured the application layout shell to completely isolate operational permissions. Cashiers are restricted to POS Checkout, Inventory, Sales History, and Register Shift tabs. Owners are restricted to SaaS Operations Overview, Demand Forecast, Restock Center, Analytics, MLOps Health, Inventory, and Reports tabs. Manual route overrides dynamically fall back.
- **POS Checkout & Invoicing Redesign:** Rebuilt the checkout cart to span the left pane of a premium invoicing grid layout, with invoice pricing details on the right.
- **Dedicated Sidebar Navigation Tabs:** Converted previously nested Sales History and Active Register Shift modals into clean, inline sidebar tab view screens.
- **Sleek Reports Tab:** Implemented a fully functional Premium Executive Reports console featuring total sales revenue, Cost of Goods Sold (COGS), Gross Profit, Net Profit Margin (%), payment gateway shares (Cash vs. Card vs. QR Code), and a live Inventory Asset Valuation & Stock Ledger detailing product-level locked capital.
- **Corporate Print Formatting:** Includes a dedicated printer action button with CSS `@media print` style sheets, formatting clean high-contrast black-and-white corporate statements optimized for tax filing and audits.
- **Visual Enhancements:** Applied rich glassmorphism dark-theme overrides, neon indicator highlights, smooth scale-up hover animations, and customized calculator-styled counted cash inputs.

### M. Security Hardening & Multi-Tenant Isolation
- **Fail-Closed Multi-Tenancy & Queue Isolation:** `TenantScope` fails closed in HTTP contexts without an active tenant, `BelongsToTenant` forces the active `tenant_id` on creation and blocks reassignment on updates, and `AppServiceProvider` propagates and tears down `TenantManager` context across queued jobs.
- **Server-Side Authentication, RBAC & CSRF:** All `/api/*` endpoints enforce session or bearer-token authentication (`tenant.auth` / `saas.admin`), `owner` vs. `cashier` role checks (`tenant.role:owner`), `VerifyApiCsrf` on state-changing browser API calls, session regeneration on login, and `POST`-only logout routes (`/logout`, `/saas-admin/logout`).
- **Cross-Tenant IDOR & Concurrency Protection:** Foreign references (`supplier_id`, `product_id`, `shift_id`) are validated against the active `tenant_id`, and stock deduction / PO receipt run inside `DB::transaction` with `lockForUpdate()`.
- **Rate Limiting, Headers & XSS Elimination:** Added throttling for login (`5/min`), API (`60/min`), and ML forecasts (`15/min`), restrictive `config/cors.php`, encrypted/secure session cookie defaults, HTTP security headers (`SecurityHeaders`), declarative SVG barcode rendering (zero `v-html` sinks), and `@js(...)` Blade serialization.
- **Security Regression Suite:** Added `tests/Feature/SecurityHardeningTest.php` covering auth gates, RBAC, IDOR prevention, XSS SKU validation, admin login throttling, and queue context teardown.