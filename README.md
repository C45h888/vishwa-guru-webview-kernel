# Temple Trust Management System

## Overview

The Temple Trust Management System is a modern, secure, and maintainable web platform designed to digitally manage the day-to-day operations of a temple trust. Rather than functioning as a simple informational website, the platform is intended to become the central operational system for managing donations, religious services, temple events, volunteer administration, financial records, trustee operations, and public engagement.

The objective of this project is to provide a long-term software platform capable of supporting the administrative and financial operations of a temple trust while maintaining a clean user experience for devotees, trustees, volunteers, and administrators. The system has been designed with maintainability, security, and operational stability as primary engineering goals.

Unlike many modern web applications that introduce unnecessary architectural complexity through multiple frontend and backend frameworks, this project intentionally embraces a mature and proven server-rendered architecture. Laravel provides a comprehensive application framework that allows the project to remain cohesive while reducing the operational burden associated with maintaining separate frontend and backend services.

The repository should always prioritize correctness, readability, maintainability, and security over unnecessary technical complexity.

---

# Vision

The long-term vision of this project is to establish a production-grade management platform capable of serving temple organizations of varying sizes while remaining modular enough for future expansion.

The platform is intended to evolve beyond online donations and become the digital operating system of the trust. Future capabilities may include online seva and pooja bookings, event scheduling, volunteer coordination, financial reporting, trustee administration, document management, digital receipt generation, announcement publishing, image galleries, livestream integration, and other operational modules as required by the organization.

Every feature introduced into the system should contribute toward this long-term vision while preserving architectural consistency.

---

# Engineering Philosophy

This repository follows a backend-first development philosophy.

The backend represents the business authority of the system and is developed before any presentation layer is constructed. Business rules, database design, payment processing, authentication, authorization, and security policies are considered foundational components that define the behavior of the application.

Only after these foundations are complete will frontend components be developed.

The project intentionally avoids building visual interfaces before the underlying business processes have been fully defined and validated.

This approach ensures that user interfaces become representations of stable business workflows rather than defining the workflows themselves.

---

# Core Objectives

The primary objectives of this project are to create a platform that is secure, maintainable, extensible, and operationally reliable.

Every architectural decision should contribute toward one or more of the following goals:

* Secure financial transaction processing.
* Reliable donation management.
* Accurate accounting and reporting.
* Simple administrative workflows.
* Clear auditability of operational changes.
* Long-term maintainability.
* Low operational complexity.
* High code readability.
* Framework-native implementation wherever possible.

The project deliberately avoids introducing unnecessary technologies when the framework already provides a mature and well-supported solution.

---

# Technology Stack

The application is built upon technologies selected for their maturity, ecosystem stability, and long-term maintainability.

**Application Framework**

Laravel

Laravel serves as the primary application framework responsible for routing, authentication, authorization, business logic, database interactions, validation, queues, scheduling, notifications, API endpoints, and administrative workflows.

**Programming Language**

PHP

PHP provides a stable, mature, and production-proven runtime with decades of ecosystem support. Laravel leverages modern PHP language features while maintaining excellent performance and security.

**Frontend**

Svelte 5 (components) + Inertia 2 (server-driven SPA bridge)

The frontend is built as a Svelte 5 + Inertia 2 single-page application
mounted through the single Laravel Blade view (`resources/views/app.blade.php`)
that exists ONLY as the Inertia root shell. Server-driven navigation comes
from `Inertia::render` responses in controllers; client components live
under `resources/js/domains/<Domain>/` (one folder per business kernel)
plus a `resources/js/shared/` cross-cutting layer.

**Styling**

Tailwind CSS + shadcn-svelte (bits-ui) UI primitives

Tailwind provides the utility-first design system; shadcn-svelte (built on
bits-ui) supplies accessible, framework-native UI primitives that match
Svelte 5 idioms.

**Frontend Build**

Vite 5 + laravel-vite-plugin. Path aliases:
`$shared/*` → `resources/js/shared/*`, `$domains/*` → `resources/js/domains/*`.

**Database**

Neon PostgreSQL

Neon provides a fully managed PostgreSQL service while maintaining complete compatibility with standard PostgreSQL deployments. This allows development to begin quickly while preserving future deployment flexibility.

**Object Relational Mapping**

Laravel Eloquent ORM

Eloquent provides expressive, maintainable, and secure database interactions while supporting migrations, relationships, eager loading, scopes, factories, and soft deletion.

**Payments**

Primary Gateway: Razorpay

Secondary Gateway: PayPal

Razorpay serves as the primary payment processor for domestic transactions, while PayPal provides support for international donations where appropriate.

**Caching and Queues**

Redis (active)

Redis is active in the codebase: SETEX dedupe for webhook + idempotency
middleware, and the Cms resolved-page cache. The connection is reached
exclusively through `App\Redis\Contracts\RedisConnectorContract` — kernel
code never calls `Illuminate\Support\Facades\Redis` directly.

---

# Repository Structure

The application follows Laravel's standard directory structure wherever
possible (`app/`, `bootstrap/`, `config/`, `database/`, `routes/`,
`resources/`, `tests/`), with one architectural addition: the
business code under `app/` is partitioned into **ten kernels**.

| Kernel | Owns | Landing page |
|---|---|---|
| `app/Campaigns/` | Cause-side donation lifecycle (slug, target, dates, state) | [`app/Campaigns/Kernel.md`](app/Campaigns/Kernel.md) |
| `app/Cms/` | Public-content orchestration (static pages, hero banners, contact info, rendering pipeline) | [`app/Cms/Kernel.md`](app/Cms/Kernel.md) |
| `app/Events/` | Temple events read surface + admin mutations | [`app/Events/Kernel.md`](app/Events/Kernel.md) |
| `app/Gallery/` | Photo galleries read surface | [`app/Gallery/Kernel.md`](app/Gallery/Kernel.md) |
| `app/Payments/` | Money-side lifecycle (intent → verify → capture → receipt → refund); Razorpay + PayPal gateway adapters; receipt rendering; file-asset storage | [`app/Payments/Kernel.md`](app/Payments/Kernel.md) |
| `app/Persistence/` | Persistence-adapter boundary (`PersistenceAdapterContract`), `RepositoryRegistry`, `EntityId` value object | [`app/Persistence/Kernel.md`](app/Persistence/Kernel.md) |
| `app/Redis/` | Redis connection surface (`RedisConnectorContract`) | [`app/Redis/Kernel.md`](app/Redis/Kernel.md) |
| `app/Queue/` | Queue connection surface (`QueueConnectorContract`) | [`app/Queue/Kernel.md`](app/Queue/Kernel.md) |
| `app/Runtime/` | Failure state machine, diagnostics, console commands, validation, HTTP middleware | [`app/Runtime/Kernel.md`](app/Runtime/Kernel.md) |
| `app/Shared/` | Architectural root — `ConfigurationContract`, `EnvironmentContract`, `ModuleContract`, base value-object / service / repository contracts | [`app/Shared/Kernel.md`](app/Shared/Kernel.md) |

Every kernel directory contains a `Kernel.md` landing page with the
same five-section template (Boundaries → Contracts → Providers → FSMs →
Tests). When a new kernel is added, its `Kernel.md` lands in the same
commit.

The `ModuleContract` discovery seam (`App\Shared\Contracts\ModuleContract`)
is implemented only by the four content kernels (`CampaignsModule`,
`CmsModule`, `EventsModule`, `GalleryModule`). The six infrastructure +
foundation kernels (Shared, Persistence, Redis, Queue, Runtime, Payments)
do not implement it — the asymmetry is documented inside each
`Kernel.md`.

The repository is organized to encourage long-term maintainability.

Documentation exists independently from application code so that architectural decisions remain discoverable.

The application itself follows Laravel's standard directory structure wherever possible to maximize compatibility with framework documentation and community tooling.

Custom abstractions should only be introduced when they provide measurable improvements in maintainability or business clarity.

Framework conventions take precedence over custom architectural patterns.

---

# Development Workflow

Development follows a structured progression beginning with documentation and architectural planning before implementation.

The first development phase establishes the project's engineering foundations through repository documentation, coding standards, architectural guidelines, environment configuration, and database connectivity.

The second phase focuses on backend implementation, including authentication, authorization, domain models, database migrations, service classes, payment infrastructure, notification systems, and administrative capabilities.

The final phase introduces frontend presentation using Svelte 5 components
mounted through Inertia 2, Tailwind CSS for utility-first styling, and
shadcn-svelte (bits-ui) for accessible UI primitives. User interface
development is performed only after backend workflows have reached functional
stability.

Testing, documentation updates, and security review accompany every development milestone.

---

# Initial Project Modules

The first production release is expected to include user authentication, role-based authorization, donation management, payment processing, receipt generation, temple service bookings, event management, administrative dashboards, volunteer management, trustee administration, announcement publishing, media galleries, audit logging, reporting, and notification services.

Each module should remain independently maintainable while integrating seamlessly with the overall application architecture.

---

# Security Principles

Security is treated as a foundational design requirement rather than a feature added after implementation.

All user input must be validated.

Authorization policies must be enforced at the application level.

Financial transactions must always be verified through gateway callbacks before being considered successful.

Administrative actions should be auditable.

Sensitive credentials must never be committed to source control.

Business logic should remain within dedicated service classes rather than controllers or views.

Every financial operation should generate sufficient records to support future auditing and reconciliation.

---

# Deployment Strategy

Development environments utilize Neon PostgreSQL as the primary managed database.

Production deployments may continue using Neon or migrate to a self-managed PostgreSQL deployment depending on operational requirements.

The compose stack does not start PostgreSQL. `DATABASE_URL` supplies the
database connection, and container startup never runs migrations. Database
schema changes remain explicit operator actions.

Redis remains required for queues, idempotency fast paths, webhook replay
protection, the CMS page cache, the sitemap cache, and runtime diagnostics.
Its ownership depends on the deployment:

```bash
# Local development: start an application-owned Redis container.
docker compose -f docker-compose.yml -f docker-compose.local.yml up -d

# VPS: use the Redis service on the Nhost substrate network.
docker compose -f docker-compose.yml -f docker-compose.vps.yml up -d
```

The VPS overlay attaches every application process to `nhost-kamesh-net`.
The substrate Redis service is reachable as `redis` and has no published host
port. Its `volatile-lru` policy may evict expiring cache and dedupe keys, but
does not silently evict non-expiring queue entries. Moving the application
database from Neon to the Nhost PostgreSQL service is a separate cutover and
is not performed by either compose file.

The application is designed to remain infrastructure-independent through Laravel's abstraction layers.

Future deployment targets may include VPS environments, cloud virtual machines, containerized infrastructure, or managed hosting providers.

The application should remain portable across deployment environments with minimal configuration changes.

---

# Neon Setup

The application targets [Neon](https://neon.tech) PostgreSQL as its production database. The runtime ships with a dedicated `neon` connection preset in `config/database.php` that forces `sslmode=require` and sets `application_name=temple-trust` for query observability.

## One-time Neon project setup

1. Create a Neon project at <https://console.neon.tech>.
2. Copy the connection string from the Neon console → **Connection Details** → **Connection string**.
3. The string looks like:
   ```
   postgresql://neondb_owner:secret@ep-cool-name-123456.us-east-2.aws.neon.tech/neondb?sslmode=require
   ```
4. Add to your `.env` (DO NOT commit the real secret):
   ```bash
   DATABASE_URL=postgresql://neondb_owner:REAL_SECRET@ep-YOUR-BRANCH.region.aws.neon.tech/neondb?sslmode=require&channel_binding=require
   DB_CONNECTION=neon
   ```
5. Set `NEON_BRANCH` (e.g. `main`) and `NEON_ROLE` (`app` for runtime, `owner` for migrations).

## Apply the canonical schema

The schema lives at `schema-neon/V1-schema.sql`. The Laravel migration
`database/migrations/2026_07_16_000001_k_bootstrap_create_v1_schema_postgres.php`
loads it via `DB::unprepared()`. All migration filenames in
`database/migrations/` use the prefix `k_<kernel>_` between the timestamp
and the slug so the owning kernel is visible at a glance. To apply:

```bash
DB_CONNECTION=neon php artisan migrate
```

The schema's `CREATE EXTENSION IF NOT EXISTS` statements install `pgcrypto`, `citext`, and `btree_gist`. If your Neon role lacks `CREATE EXTENSION` permission, Postgres returns a clear error — grant the privilege or use the Neon **Owner** role for migrations.

## Verify the connection

```bash
php artisan temple:neon:ping
```

Outputs a table with: host, database, username, role, SSL mode, channel binding, application name, pool status, and probe results (reachability, SSL active, role, extensions, server version). Exit code `0` = healthy; `1` = investigate.

For a quick liveness check without Neon-specific concerns:

```bash
curl http://localhost:8000/health | jq '.subsystems.neon'
```

## Role separation (recommended)

| Role | Grants | Used by |
|---|---|---|
| `owner` | DDL (CREATE/ALTER/DROP), CREATE EXTENSION | `php artisan migrate` |
| `app` | SELECT/INSERT/UPDATE/DELETE on domain tables | Runtime requests |
| `reader` | SELECT only | Future read replicas |

Grant at the Neon console under **Settings → Roles**. The role in use is determined by the `NEON_ROLE` env key and surfaced in `temple:neon:ping` output. **Never** use `owner` for runtime — it violates least-privilege.

## SSL / TLS

Neon requires SSL. The `neon` connection preset enforces `sslmode=require`. For stricter verification:

- `sslmode=verify-ca` — validate the server's certificate against a CA bundle
- `sslmode=verify-full` — additionally validate the hostname

The `temple:neon:ping` probe reports whether the active connection is using SSL via `SHOW ssl`.

---

# Project Philosophy

The objective of this repository is not merely to produce a functioning website but to establish a maintainable software platform capable of serving the operational needs of a temple trust for many years.

Architectural simplicity, framework-native implementation, comprehensive documentation, and disciplined engineering practices are valued above unnecessary complexity.

Every contribution should improve the clarity, reliability, security, and maintainability of the system while respecting Laravel's established conventions and the long-term vision of the project.

This repository is intended to become the authoritative digital platform supporting the trust's operations and should therefore be developed
