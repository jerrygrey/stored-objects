# Agent Instructions
Read this entire file before starting any task.

## Tech Stack
- PHP 8.6 with PHP Data Objects (PDO) and Sqids-PHP
- GitHub Actions for CI

## Scope & Planning

### Plan first
Outline a brief, step-by-step plan before editing files on multi-step tasks.

### Surgical diffs
Change one logical slice at a time; every modified line must trace directly to the user request.

### Strict scope
Touch only required files—never refactor working adjacent code or run unrequested formatting sweeps.

### Flag, don't fix
Note unrelated bugs or improvements in your response or a `TODO`; do not alter unrelated code.

### Git & PR workflow
- Create a feature branch and open a Pull Request for review and approval when completing changes.
- Never push directly to `main`. Delete unused branches after the work is completed.
- Always open a new Pull Request for each separate piece of work, never add it to an open one.

### Dependency hygiene
Register any new package ecosystem (e.g., `github-actions`) in `.github/dependabot.yml` for automated security updates.

## Code Quality

### Keep it simple
Write the simplest working solution; avoid premature abstractions, speculative wrappers, and over-engineering.

### Reuse & match patterns
Check existing helpers first and follow the project's established naming, layout, and conventions.

### Zero clutter
Leave no dead code, unused imports, commented-out blocks, or redundant comments.

### Strict typing
Annotate all function parameters, return types, and variables (`declare(strict_types=1);`).

### Safe error handling
Catch specific exceptions only; log sanitized, structured errors internally and return generic decoy responses without stack traces.

### Small units
Keep functions focused on one task and modules single-responsibility.

## Verification
After making any code changes, you run:
1. `php -l src/*.php`

Fix all errors and warnings before finishing.

### Two-strike limit
If a fix or test fails twice, stop patching, explain the root cause, and ask for input.

### Summarize concisely
Briefly explain changes, trade-offs, and edge cases.

## Never-Touch Boundaries
Never commit secrets, passwords, and API keys.

Do not modify without explicit approval:
- `.env*` files and secrets
- CI/CD, deployment, and infra configs
- Database migrations and core schemas
- Lockfiles (unless explicitly updating dependencies)

## Self-Correcting Rules Engine
This file contains a growing ruleset that improves over time. **At session start, read the entire "Learned Rules" section before doing anything.**

### How it works
1. When the user corrects you or you make a mistake, **immediately append a new rule** to the "Learned Rules" section at the bottom of this file.
2. Rules are numbered sequentially and written as clear, imperative instructions.
3. Format: N. CATEGORY Never/Always do X - because Y.
4. Categories: "[CODE]", "[ARCH]", "[TOOL]", "[PROCESS]", "[DATA]", "[UX]", "[OTHER]"
5. Before starting any task, scan all rules below for relevant constraints.
6. If two rules conflict, the higher-numbered (newer) rule wins.
7. Never delete rules. If a rule becomes obsolete, append a new rule that supersedes it.

### When to add a rule

- User explicitly corrects your output ("no. do it this way")
- User rejects a file, approach, or pattern
- You hit a bug caused by a wrong assumption about this codebase
- User states a preference ("always use X", "never do Y")

### Rule format example

...
14. [CODE] Always use 'bun' instead of 'npm' - user preference, bun is installed globally.
15. [STYLE] Never add emojis to commit messages - project convention.
16. [ARCH] API routes live in src/server/routes/, not src/api/ - existing codebase pattern.
...

---

## Learned Rules
<!-- New rules are appended below this line. Do not edit above this section. -->
1. [CODE] Always keep `__debugInfo()` in `stored_object` active, never remove it as dead code - because the user wants it available for debugging.
2. [PROCESS] Always commit test files in `tests/` with a code change, and confirm they fail without it - because the user wants tests that catch the issue, not throwaway checks.
3. [CODE] Always apply modern PHP best practices to new and changed code, even where older code does otherwise - because this is an old codebase being modernised.
4. [TOOL] Always write tests with PHPUnit and run `vendor/bin/phpunit` after code changes, never hand-written test scripts - user preference.
5. [CODE] Always write readable tests: one behaviour per test with plain values as test data, never closures packed into data providers - because the user found them hard to read.
6. [ARCH] Always use namespaces and PascalCase names for library classes, moved in one dedicated rename PR - because the user chose to modernise naming despite breaking existing callers.
7. [CODE] Always format PHP like `stored-objects.php`: opening brace on the same line as the class or function, `name (  )` spacing, tabs, and a blank line inside the braces - never put the opening brace on its own line, because the user wants one style everywhere.
8. [TOOL] Always target and test on PHP 8.6.1 or later, never an older version - because the user wants the latest PHP.
9. [ARCH] Always put library classes in `src/`, one class per file, under the `StoredObjects` namespace - because the old root files were moved there; where rules 1 and 7 say `stored_object` or `stored-objects.php`, read `StoredObject` and `src/StoredObjects.php`.
10. [TOOL] Always use the `sqids/sqids` Composer package for tokens, never a bundled or custom Sqids class - user preference.
11. [TOOL] Always use the latest MariaDB version (`mariadb:latest`) in CI, never pin an older release - user preference.
12. [ARCH] Always load `_arr` columns as normal properties together with the object, never return references from `__get()` to make changes to unread arrays work - user preference in PR 32.
