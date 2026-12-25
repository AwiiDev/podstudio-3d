// Copies the built studio (podstudio-3d/assets/build) into demo/studio for the static demo.
// Run `npm run build` in podstudio-3d/studio first.
import { cpSync, existsSync, readFileSync, rmSync, writeFileSync, mkdirSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = join(dirname(fileURLToPath(import.meta.url)), '..');
const build = join(root, 'podstudio-3d', 'assets', 'build');
const manifestPath = join(build, '.vite', 'manifest.json');
const out = join(root, 'demo', 'studio');

if (!existsSync(manifestPath)) {
    console.error('Studio build not found. Run "npm ci && npm run build" in podstudio-3d/studio first.');
    process.exit(1);
}

const manifest = JSON.parse(readFileSync(manifestPath, 'utf8'));
const entry = manifest['src/loader.ts'];
if (!entry || !entry.file) {
    console.error('No src/loader.ts entry in the manifest.');
    process.exit(1);
}

rmSync(out, { recursive: true, force: true });
mkdirSync(out, { recursive: true });
cpSync(join(build, 'assets'), join(out, 'assets'), { recursive: true });
writeFileSync(join(out, 'loader.js'), `import './${entry.file}';\n`);
console.log(`demo/studio ready (entry ${entry.file}).`);
