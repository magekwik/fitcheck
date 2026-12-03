import { bindings, defineConfig, triggers } from "cf/config";

export default defineConfig({
  worker: {
    name: "magekwik-fitcheck-page",
    compatibilityDate: "2026-12-01",
    entrypoint: "./src/index.ts",
    env: { ASSETS: bindings.assets() },
    assets: { htmlHandling: "none", notFoundHandling: "none", runWorkerFirst: true },
    triggers: [
      triggers.fetch({ pattern: "magekwik.com/fitcheck", zone: "magekwik.com" }),
      triggers.fetch({ pattern: "magekwik.com/fitcheck/*", zone: "magekwik.com" }),
    ],
  },
});
