import tailwindcss from '@tailwindcss/vite';
import react from '@vitejs/plugin-react';
import { defineConfig } from 'vite';
import { sunrice } from '@imajiner/admin-sdk/vite';

// The admin bundle (dist/): the AiAssistant/ pages, using the panel's React, Inertia and UI.
export default defineConfig({
    plugins: [react(), tailwindcss(), sunrice({ entry: 'resources/js/admin.tsx' })],
    // Library mode leaves process.env in dependencies; the browser has none.
    define: { 'process.env.NODE_ENV': JSON.stringify('production') },
    // Library mode doesn't minify ES output by default; the chat's Markdown and the AI SDK are big.
    build: { minify: 'terser' },
});
