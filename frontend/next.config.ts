import type { NextConfig } from "next";

const nextConfig: NextConfig = {
  // Emits .next/standalone with a self-contained server.js, so the runtime
  // image carries the app and the handful of modules it actually needs rather
  // than the whole node_modules tree.
  output: "standalone",
};

export default nextConfig;
