# EDUVERSE frontend

Independent React single-page application for the EDUVERSE education
marketplace. This repository contains the initial responsive app shell,
feature-route placeholders, React Router, TanStack Query, Tailwind CSS, and
shadcn/ui primitives.

## Requirements

- Node.js 22.12+ (or 20.19+) and npm

## Local development

```powershell
npm install
npm run dev
```

Run the production build and lint checks with:

```powershell
npm run build
npm run lint
```

The current routes are navigation scaffolding only. Authentication, tenant
resolution, API integration, and product workflows are not implemented. Do not
treat client-side route visibility as authorization; the backend remains the
security boundary.

## License and repository security

The repository is marked `UNLICENSED` and is intended to be private. `LICENSE`
covers only original EDUVERSE-specific materials; Vite/shadcn scaffolding,
third-party assets, fonts, and packages remain under their upstream terms.
Local environment files, dependencies, and build output are excluded by
`.gitignore`. Dependabot is configured to check npm dependencies weekly.
