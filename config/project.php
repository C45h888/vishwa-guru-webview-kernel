<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Project Identity
    |--------------------------------------------------------------------------
    |
    | The project this runtime is bound to. Every project-scoped table in the
    | schema carries a NOT NULL `project_id` column (CHAR(26) ULID) and this
    | value is stamped on every write the repositories perform.
    |
    | The project registry itself (`platform.projects`) is owned by the data
    | substrate, not by this application. This key only names WHICH registered
    | project this runtime writes as; it never creates or mutates one.
    |
    | The value MUST be a 26-character Crockford Base32 ULID. It is validated
    | by App\Shared\ValueObjects\ProjectId when the container first resolves
    | it, so a malformed or missing value fails loudly at the first write
    | rather than silently inserting a wrong scope.
    |
    | No default is provided on purpose. A runtime that writes to a
    | project-scoped database without declaring its project is a
    | misconfiguration, not a fallback case.
    |
    */

    'id' => env('PROJECT_ID'),

    /*
    |--------------------------------------------------------------------------
    | Project Descriptor (informational)
    |--------------------------------------------------------------------------
    |
    | Mirrors the `application_slug` / `environment` columns on
    | `platform.projects`. These are read-only labels used by diagnostics and
    | by `temple:project:show`; the authoritative scope is `project.id`.
    |
    */

    'slug' => env('PROJECT_SLUG', 'vishwa-guru'),

    'environment' => env('PROJECT_ENVIRONMENT', env('APP_ENV', 'production')),

];
