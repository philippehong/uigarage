<!-- rule-meta
description: Database query safety, migration conventions, and MariaDB-specific gotchas.
globs: ["**/*.php"]
alwaysApply: false
-->

# Rule: Database & Migration Safety

## Purpose

This project runs MariaDB in production with real customer data. Bad queries cause slow page loads (N+1), bad migrations cause downtime, and missing indexes cause full table scans. Follow these rules to prevent all three.

---

## N+1 Query Prevention

### Always Eager-Load Relationships

When accessing related models in a loop, collection, or serialized response, use `with()` to eager-load:

```php
// WRONG — executes 1 query per site (N+1)
$sites = Site::all();
foreach ($sites as $site) {
    echo $site->user->name; // lazy-loads User each iteration
}

// RIGHT — executes exactly 2 queries
$sites = Site::with('user')->get();
foreach ($sites as $site) {
    echo $site->user->name; // already loaded
}
```

### Nested Relationships

For deeper nesting, use dot notation:

```php
Site::with(['user', 'keywords.conversions'])->get();
```

### Inertia Responses

When passing data to `Inertia::render()`, eager-load everything the page needs in the controller — the frontend can't lazy-load:

```php
return Inertia::render('Sites/Show', [
    'site' => $site->load(['keywords', 'integrations']),
]);
```

### Detection

If you suspect N+1 queries, enable Laravel Debugbar or add `Model::preventLazyLoading()` in `AppServiceProvider::boot()` during development to throw exceptions on lazy loads.

---

## Indexing Strategy

### When To Add Indexes

Add an index on any column used in:
- `where()` clauses (especially on foreign keys)
- `orderBy()` clauses
- `join()` conditions
- `unique()` constraints (these create an index automatically)

### Foreign Key Indexes

Every `foreignId()` or `unsignedBigInteger()` used as a foreign key MUST have an index. Laravel's `foreignId()->constrained()` adds the index automatically, but if you use `unsignedBigInteger()` manually, add `->index()`:

```php
$table->unsignedBigInteger('site_id')->index();
$table->foreign('site_id')->references('id')->on('sites');
```

### Composite Indexes

For queries that filter on multiple columns, use a composite index. Column order matters — put the most selective column first:

```php
// For: WHERE site_id = ? AND date >= ?
$table->index(['site_id', 'date']);
```

---

## Migration Safety

### Non-Nullable Columns on Existing Tables

Never add a non-nullable column without a default to a table that already has data. MariaDB will fail or insert empty strings:

```php
// WRONG — will fail on tables with existing rows
$table->string('api_key');

// RIGHT — provide a default, or make it nullable
$table->string('api_key')->nullable();
// OR
$table->string('api_key')->default('');
```

### String Column Lengths

Always specify explicit lengths for string columns. MariaDB defaults to `VARCHAR(255)`, but being explicit prevents surprises and documents intent:

```php
$table->string('domain', 253);      // max DNS domain length
$table->string('api_key', 64);      // specific token format
$table->string('name', 100);        // reasonable user name limit
```

### Reversible Migrations

Every migration MUST implement `down()`. For `create` migrations, `down()` drops the table. For `alter` migrations, `down()` reverses the specific change:

```php
public function up(): void
{
    Schema::table('sites', function (Blueprint $table) {
        $table->string('dominant_hue', 16)->nullable()->after('page_type');
    });
}

public function down(): void
{
    Schema::table('sites', function (Blueprint $table) {
        $table->dropColumn('bing_api_key');
    });
}
```

### Column Placement

Use `after()` to place new columns logically in the table rather than appending to the end. Groups related columns together and makes `DESCRIBE table` easier to read.

### Multi-Table Migrations

When a migration modifies multiple tables that depend on each other, wrap it in a transaction so a partial failure doesn't leave the schema in a broken state:

```php
public function up(): void
{
    DB::transaction(function () {
        Schema::create('conversions', function (Blueprint $table) { ... });
        Schema::table('keywords', function (Blueprint $table) {
            $table->foreignId('conversion_id')->nullable()->constrained();
        });
    });
}
```

**Note:** MariaDB does NOT support transactional DDL for all operations (e.g., `CREATE TABLE` is implicitly committed). The transaction primarily protects DML operations within the migration. For DDL-heavy migrations, test thoroughly in staging first.

---

## Query Performance

### Avoid `SELECT *`

When you only need specific columns, use `select()` to reduce memory usage:

```php
$domains = Site::where('user_id', $userId)->pluck('domain');
// or
$sites = Site::select(['id', 'domain', 'status'])->where('user_id', $userId)->get();
```

### Chunking Large Datasets

When processing thousands of records (e.g., keyword sync jobs), use `chunk()` or `lazy()` to avoid loading everything into memory:

```php
Keyword::where('site_id', $siteId)->chunk(500, function ($keywords) {
    foreach ($keywords as $keyword) {
        // process
    }
});
```

### No Raw Queries With User Input

Per `.ai/rules/security.md`: never use `DB::raw()` or `DB::select()` with user-provided values. Use Eloquent or the query builder, which parameterize automatically.
