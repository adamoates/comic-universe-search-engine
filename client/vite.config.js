import { defineConfig } from "vite";
import react from "@vitejs/plugin-react";

const API_TARGET = process.env.API_URL ?? "http://localhost:8000";

export default defineConfig({
  plugins: [react()],
  server: {
    port: 3000,
    host: true,
    proxy: {
      "/api": API_TARGET,
      "/sanctum": API_TARGET,
      // Exact matches only: the SPA serves its own /reset-password/{token} page.
      "^/(login|logout|register|forgot-password|reset-password)$": API_TARGET,
    },
  },
  test: {
    environment: "jsdom",
  },
});
