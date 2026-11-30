import { fileURLToPath, URL } from "node:url";
import { defineConfig } from "vitest/config";
import vue from "@vitejs/plugin-vue";

export default defineConfig({
  plugins: [vue()],
  base: "/client/",
  resolve: { alias: { "@": fileURLToPath(new URL("./src", import.meta.url)) } },
  build: {
    outDir: "dist",
    emptyOutDir: true,
    manifest: true,
    sourcemap: false,
  },
  // Same-origin requests in production; use a local isolated Laravel server during development.
  server: {
    proxy: {
      "/v1": "http://127.0.0.1:8081",
      "/themes": "http://127.0.0.1:8081",
    },
  },
  test: {
    environment: "jsdom",
    restoreMocks: true,
    clearMocks: true,
    include: ["tests/**/*.test.ts"],
  },
});
