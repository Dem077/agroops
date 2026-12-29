import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import { createHash } from 'node:crypto';
import { readFileSync } from 'node:fs';

export default defineConfig({
    plugins: [
        laravel({ input: ['resources/css/app.css', 'resources/js/app.js'], refresh: true }),
        {
            name: 'agronat-pwa-version',
            generateBundle(_options, bundle) {
                const build = createHash('sha256');
                build.update(Object.keys(bundle).filter(name => /^assets\/.*\.(css|js)$/.test(name)).sort().join('|'));
                for (const file of ['sw.js', 'offline.html', 'manifest.webmanifest', 'agro-logo.svg', 'icons/icon-192.png', 'icons/icon-512.png', 'icons/icon-maskable.png']) build.update(readFileSync(`public/${file}`));
                const version = build.digest('hex').slice(0, 20);
                this.emitFile({ type: 'asset', fileName: 'pwa-version.js', source: `self.AGRO_BUILD_VERSION = ${JSON.stringify(version)};\n` });
            },
        },
    ],
});
