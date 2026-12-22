import { defineConfig } from "vite";
import react from "@vitejs/plugin-react";

const API_TARGET = process.env.API_URL ?? "http://app:4000";

export default defineConfig({
  plugins: [react()],
  server: {
    port: 3000,
    host: true,
    proxy: Object.fromEntries(
      [
        "/api",
        "/sanctum",
        "/login",
        "/logout",
        "/register",
        "/forgot-password",
        "/reset-password",
      ].map((path) => [path, API_TARGET])
    ),
  },
  test: {
    environment: "jsdom",
  },
});
