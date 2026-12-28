import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import { readFileSync, writeFileSync, existsSync } from 'fs';
import { resolve } from 'path';

/**
 * Plugin que procesa docs/MANUAL.md en cada build y genera
 * public/manual-meta.json con la fecha de actualización y lista
 * de capítulos, garantizando que la vista siempre muestre el
 * contenido más reciente tras un `npm run build`.
 */
function manualProcessorPlugin() {
    return {
        name: 'manual-processor',
        buildStart() {
            const manualPath = resolve(import.meta.dirname, 'docs/MANUAL.md');
            if (!existsSync(manualPath)) return;

            const content = readFileSync(manualPath, 'utf8');
            const chapters = [];

            content.split('\n').forEach(line => {
                const match = line.match(/^## (.+)$/);
                if (match) {
                    const title = match[1].trim();
                    const slug = title
                        .toLowerCase()
                        .replace(/[áéíóú]/g, c => ({ á:'a',é:'e',í:'i',ó:'o',ú:'u' }[c] || c))
                        .replace(/[^a-z0-9\s-]/g, '')
                        .replace(/[\s-]+/g, '-')
                        .trim();
                    chapters.push({ title, slug });
                }
            });

            const meta = {
                updatedAt: new Date().toISOString(),
                chaptersCount: chapters.length,
                chapters,
            };

            const outputPath = resolve(import.meta.dirname, 'public/manual-meta.json');
            writeFileSync(outputPath, JSON.stringify(meta, null, 2), 'utf8');
            console.log(`[manual-processor] Procesados ${chapters.length} capítulos → public/manual-meta.json`);
        },
    };
}

export default defineConfig({
    esbuild: {
        drop: ['console', 'debugger'],
    },
    server: {
        host: '127.0.0.1',
    },
    plugins: [
        manualProcessorPlugin(),
        laravel({
            input: [
                'resources/css/app.css',
                'resources/css/plano-digital.css',
                'resources/js/app.js',
                'resources/js/dashboard.js',
                'resources/js/tablero.js',
                'resources/js/centro-atencion.js',
                'resources/js/pages/reportes-cumplimiento-escuelas.js',
                'resources/js/pages/reportes-salas-estudio.js',
                'resources/js/pages/mapas-create.js',
                'resources/js/pages/espacios-index.js',
                'resources/js/pages/espacios-edit.js',
                'resources/js/pages/reservas-solicitudes.js',
                'resources/js/pages/reservas-index.js',
                'resources/js/pages/usuarios-edit.js',
                'resources/js/pages/universidades-edit.js',
                'resources/js/pages/profesores-edit.js',
                'resources/js/pages/init-step2-logo.js',
                'resources/js/pages/livewire-map-editor.js',
                'resources/js/pages/livewire-permissions-table.js',
                'resources/js/pages/livewire-reservations-table.js',
                'resources/js/pages/crear-reserva-tabs.js',
                'resources/js/pages/init-success.js',
                'resources/js/pages/livewire-correos-masivos.js',
                'resources/js/pages/livewire-spaces-table.js',
            ],
            refresh: true,
        }),
    ],
});
