import { cpSync, mkdirSync } from 'node:fs';
import react from '@vitejs/plugin-react';
import laravel from 'laravel-vite-plugin';
import { defineConfig } from 'vite';

// Screenshot reading runs in the browser. Its engine is self-hosted, so it works on any hosting.
const ocr = {
    name: 'ocr-assets',
    apply: 'build',
    closeBundle() {
        const to = 'public/build/ocr';
        mkdirSync(to, { recursive: true });
        cpSync('node_modules/tesseract.js/dist/worker.min.js', `${to}/worker.min.js`);
        for (const f of ['tesseract-core-lstm', 'tesseract-core-simd-lstm', 'tesseract-core-relaxedsimd-lstm']) {
            cpSync(`node_modules/tesseract.js-core/${f}.wasm.js`, `${to}/${f}.wasm.js`);
        }
        cpSync('node_modules/@tesseract.js-data/eng/4.0.0_best_int/eng.traineddata.gz', `${to}/eng.traineddata.gz`);
    },
};

export default defineConfig({
    plugins: [laravel({ input: 'resources/js/main.jsx', refresh: true }), react(), ocr],
});
