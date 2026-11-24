import { readdirSync, readFileSync, writeFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = join(dirname(fileURLToPath(import.meta.url)), '..', '..');
const srcDir = join(root, 'public', 'assets', 'admin', 'src');
const outFile = join(root, 'public', 'assets', 'admin', 'admin.js');

const files = readdirSync(srcDir).filter((f) => f.endsWith('.js')).sort();
const banner = '// GENERATED FILE - edit files in public/assets/admin/src/ and run: node core/javascript/build-admin-js.mjs\n';
const body = files.map((f) => readFileSync(join(srcDir, f), 'utf8').replace(/\s*$/, '')).join('\n\n');
writeFileSync(outFile, banner + '\n' + body + '\n');
console.log(`Built ${outFile} from ${files.length} source files.`);
