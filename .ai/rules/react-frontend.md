<!-- rule-meta
description: React, Inertia.js, Tailwind, and shadcn/ui frontend conventions
globs: ["**/*.tsx", "**/*.jsx", "**/*.ts", "**/*.js"]
alwaysApply: false
-->

# Frontend Conventions

## Stack
- **React** with TypeScript (`.tsx`)
- **Inertia.js** for page routing and server communication
- **Tailwind CSS** for styling
- **shadcn/ui** for UI components
- No separate API client — Inertia handles all server communication via `router.visit()`, `router.post()`, `useForm()`, etc.

## Component Structure
- One component per file. File name matches the component name in PascalCase.
- Use **functional components** with hooks. No class components.
- Props must be typed with a TypeScript interface defined at the top of the file.

### File Order
Organise each component file in this order:
1. Imports
2. Types / Interfaces
3. Constants (if any)
4. Helper functions (if small and file-scoped)
5. Main component
6. Sub-components (if small and tightly coupled to the main component)
7. Export

## State Management
- Use `useState` for local UI state.
- Use Inertia's `useForm()` for any form that submits to the server.
- Use Inertia's `usePage()` to access shared server data (auth user, flash messages).
- Avoid global state libraries unless there's a clear need. Prop drilling through 1-2 levels is fine.

## Inertia Patterns
- Pages live in `resources/js/Pages/` and map to Inertia controller responses.
- Use Inertia's `Link` component for navigation, not `<a>` tags.
- For forms, always use `useForm()` so you get `processing`, `errors`, and `reset()` for free.
- When explaining Inertia patterns in comments, note that Inertia replaces the traditional API + SPA pattern — it sends full page components with props from the server, so there's no separate API layer.

## Tailwind CSS
- Use Tailwind utility classes directly. No custom CSS files unless absolutely necessary.
- For complex conditional classes, use `clsx` or `cn()` from shadcn/ui utils.
- Follow a consistent spacing scale — don't mix arbitrary values like `p-[13px]` when `p-3` works.
- Responsive design: mobile-first. Use `sm:`, `md:`, `lg:` prefixes.

## shadcn/ui
- Import shadcn components from `@/components/ui/`.
- Don't modify shadcn source files directly — extend or wrap them if customisation is needed.
- When using a shadcn component, add a brief comment if the pattern isn't obvious (e.g. controlled vs uncontrolled Dialog).

## Testing (Mandatory)
- Every page or component with logic MUST have a co-located `{Name}.test.tsx` — see `.ai/rules/testing.md`.
- Every `lib/` or `hooks/` file MUST have a co-located `{name}.test.ts`.
- Use **Vitest** + **@testing-library/react** for UI; pure functions can use Vitest alone.
- Run `npm run test:unit` before marking frontend work complete.

## Naming
- Components: `PascalCase` (e.g. `ConversionHealthTable`)
- Hooks: `camelCase` with `use` prefix (e.g. `useFormHealth`)
- Utilities: `camelCase` (e.g. `formatCurrency`)
- Event handlers: `handle` prefix (e.g. `handleSubmit`, `handleDelete`)
- Boolean props/state: `is` or `has` prefix (e.g. `isLoading`, `hasError`)

## TypeScript

### General Typing
- Always type component props. Use `interface` for object shapes (props, API responses). Use `type` for unions and aliases.
- Server-side data shapes (from Inertia) should have matching TypeScript interfaces — keep these in a shared `types/` directory.
- Always type function return values for exported functions and hooks.

### Strict `any` Ban
- **Never use `any` or `as any`.** ESLint warns on `@typescript-eslint/no-explicit-any` — treat warnings as errors.
- When you don't know the type, use `unknown` and narrow with type guards (`typeof`, `instanceof`, `in`, or custom guards).
- If an external library returns `any`, wrap it in a typed helper function that casts to the correct type in one place.
- Never use `@ts-ignore`. If `@ts-expect-error` is truly necessary, add a comment explaining why and link to an issue or TODO for removing it.

### Advanced Patterns
- Use the `satisfies` operator for type-safe object literals that need inference: `const config = { ... } satisfies Config`.
- Prefer discriminated unions over optional properties when a value's shape varies by kind:
  ```tsx
  // Prefer this:
  type Result = { status: 'success'; data: User } | { status: 'error'; message: string };
  // Over this:
  type Result = { status: string; data?: User; message?: string };
  ```
- Use `Record<string, T>` instead of `{ [key: string]: T }` for index signatures.

## Dependencies & Imports

### Adding New Packages
- Before adding a new npm package, check if an existing dependency already solves the problem. Run `npm ls` or check `package.json` first.
- Prefer lightweight, well-maintained packages with built-in TypeScript types.
- Never add a package without explaining why it's needed — if committing, mention it in the commit message.
- Pin to a caret range (`^x.y.z`) so patch/minor updates flow in, but avoid `*` or `latest`.

### Import Hygiene
- No circular imports between directories. The dependency direction is:
  - `Pages/` can import from `Components/`, `hooks/`, `lib/`, `types/` — but NEVER from other `Pages/`.
  - `Components/` can import from `Components/ui/`, `hooks/`, `lib/`, `types/` — but NEVER from `Pages/`.
  - `hooks/` can import from `lib/` and `types/` — but NEVER from `Components/` or `Pages/`.
- Remove unused imports. ESLint's `no-unused-vars` and TypeScript's `noUnusedLocals` catch these.
- Use `type` imports for values used only as types to enable better tree-shaking:
  ```tsx
  import type { Site } from '@/types';
  ```
