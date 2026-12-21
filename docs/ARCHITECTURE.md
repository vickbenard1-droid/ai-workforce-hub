# AI Workforce Hub — Architecture & Architectural Decision Records (ADRs)

## 1. System Architecture
AI Workforce Hub uses a modular, decoupled SaaS architecture:
- **Backend (`backend/`)**: Laravel 13 (PHP 8.3+) RESTful API with Sanctum authentication, Redis queues/cache, Laravel Reverb-compatible WebSocket infrastructure, and PostgreSQL relational storage.
- **Frontend (`frontend/`)**: React + TypeScript + Tailwind CSS SPA with strict separation between Super Administrator and Business Owner workspaces.

## 2. Architectural Decision Records (ADRs)

### ADR-001: Shared-Database Row-Level Multi-Tenant Isolation
- **Decision**: Enforce tenant isolation in the backend via `TenantContext` singleton, `BelongsToTenant` Eloquent global scope, and `EnsureTenantAccess` middleware.
- **Rationale**: Prevents accidental cross-tenant data leakage even if a controller omits a `where('tenant_id', ...)` clause. Frontend filtering is never trusted for security.

### ADR-002: Provider-Agnostic AI Model Gateway
- **Decision**: Abstract all LLM providers behind `AiProviderInterface` with dedicated adapters for OpenAI, Anthropic Claude, Google Gemini, and Hermes AI (OpenAI-compatible).
- **Rationale**: Eliminates vendor lock-in, supports both Platform-Managed and BYOK encrypted credentials, enables automatic provider fallback, and centralizes token/credit accounting and prompt-injection filtering (`PromptInjectionGuard`).

### ADR-003: Governed Orchestration (No Unrestricted Autonomy)
- **Decision**: Tasks support dependencies, step tracking, retries, timeouts, and mandatory human-in-the-loop `ApprovalRequest` gates.
- **Rationale**: Commercial enterprise deployments require auditable, human-approved execution boundaries before agents take high-impact actions.

### ADR-004: Encrypted Secrets & Payment Gateway Abstraction
- **Decision**: Provider API keys and integration credentials use Laravel's `encrypted` cast (AES-256-CBC via `APP_KEY`) and are hidden from JSON serialization (`$hidden`). Payment billing abstracts Stripe and Paystack behind `PaymentGatewayInterface`.
