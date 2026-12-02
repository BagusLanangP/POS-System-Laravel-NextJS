import path from "node:path";
import type { NextConfig } from "next";

// Alamat Laravel. Request ke /api/* diteruskan ke sana oleh Next.js,
// jadi browser hanya bicara ke satu origin dan CORS tidak perlu diatur.
const laravelUrl = process.env.LARAVEL_URL ?? "http://127.0.0.1:8000";

const nextConfig: NextConfig = {
  turbopack: {
    // Folder frontend/ ada di dalam repo Laravel: tetapkan root ke sini supaya
    // paket di frontend/node_modules (misalnya tw-animate-css) ditemukan.
    root: path.join(__dirname),
    rules: {
      "*.css": {
        loaders: ["@tailwindcss/turbopack"],
        as: "*.css",
      },
    },
  },
  async rewrites() {
    return [
      {
        source: "/api/:path*",
        destination: `${laravelUrl}/api/:path*`,
      },
    ];
  },
};

export default nextConfig;
