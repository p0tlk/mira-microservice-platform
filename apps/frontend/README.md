# MiRa Frontend

Angular frontend for the MiRa report API. Authentication uses the official
`keycloak-js` adapter with the OpenID Connect authorization-code flow, PKCE S256,
and in-memory tokens.

## Runtime configuration

The application loads `/config/runtime-config.json` before Angular starts. The
production file can be replaced with a ConfigMap or bind mount without rebuilding
the image:

```json
{
  "apiBaseUrl": "/api",
  "keycloak": {
    "url": "http://localhost:8081",
    "realm": "mira",
    "clientId": "mira-frontend"
  }
}
```

Keycloak must allow the frontend origin and `/silent-check-sso.html` as valid
redirect URIs. Assign the `user` role for scan/report/website access and `admin`
for the administration route.

## Development server

Install dependencies and start a local development server:

```bash
npm ci
npm start
```

Once the server is running, open your browser and navigate to `http://localhost:4200/`. The application will automatically reload whenever you modify any of the source files.

## Code scaffolding

Angular CLI includes powerful code scaffolding tools. To generate a new component, run:

```bash
ng generate component component-name
```

For a complete list of available schematics (such as `components`, `directives`, or `pipes`), run:

```bash
ng generate --help
```

## Building

To build the project run:

```bash
npm run build
```

This will compile your project and store the build artifacts in the `dist/` directory. By default, the production build optimizes your application for performance and speed.

## Running unit tests

To execute unit tests with the [Vitest](https://vitest.dev/) test runner, use the following command:

```bash
npm test -- --watch=false
```

## Production container

The multi-stage image serves the SPA on port `8080`. Nginx forwards `/api/` to
the Kubernetes Service `http://mira-api:80/` and disables caching for the
mounted runtime configuration. The image is intended to run as part of the
Kubernetes bundle in `../../deploy/kubernetes`; a standalone container has no `mira-api` DNS
record and is therefore not a complete deployment.

```bash
docker build -t mira-frontend .
```

## Additional Resources

For more information on using the Angular CLI, including detailed command references, visit the [Angular CLI Overview and Command Reference](https://angular.dev/tools/cli) page.
