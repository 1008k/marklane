import {
  copyFileSync,
  existsSync,
  mkdirSync,
  readdirSync,
  readFileSync,
  rmSync,
  statSync,
  writeFileSync,
} from 'node:fs';
import { dirname, extname, join, relative, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const sourceRoot = join(root, 'node_modules', 'mermaid', 'dist');
const targetRoot = join(root, 'assets', 'vendor', 'mermaid');
const entryName = 'mermaid.esm.min.mjs';
const sourceEntry = join(sourceRoot, entryName);
const sourceChunks = join(sourceRoot, 'chunks', 'mermaid.esm.min');

if (!existsSync(sourceEntry) || !existsSync(sourceChunks)) {
  throw new Error(
    'Mermaid runtime assets are unavailable. Run bun install --frozen-lockfile first.'
  );
}

rmSync(targetRoot, { recursive: true, force: true });
mkdirSync(targetRoot, { recursive: true });
// Inspect actual ESM imports rather than paths in bundled strings or comments.
const transpiler = new Bun.Transpiler({ loader: 'js' });
function localModuleSpecifiers(source) {
  return transpiler.scan(source).imports
    .filter(({ kind, path }) =>
      (kind === 'import-statement' || kind === 'dynamic-import') &&
      /^(?:\.\/|\.\.\/)/.test(path)
    )
    .map(({ path }) => path);
}

// Preserve the upstream ESM graph but use .js for hosts without .mjs MIME mappings.
function copyModule(sourcePath, targetPath) {
  const source = readFileSync(sourcePath, 'utf8');
  const modules = new Set(localModuleSpecifiers(source));
  const rewritten = source.replace(/(["'])(\.{1,2}\/[^"'\s]*?\.mjs)\1/g, (match, quote, specifier) =>
    modules.has(specifier) ? quote + specifier.replace(/\.mjs$/, '.js') + quote : match
  );
  writeFileSync(targetPath.replace(/\.mjs$/, '.js'), rewritten);
}

copyModule(sourceEntry, join(targetRoot, entryName));

function copyRuntimeModules(sourceDir, targetDir) {
  mkdirSync(targetDir, { recursive: true });

  for (const entry of readdirSync(sourceDir)) {
    const sourcePath = join(sourceDir, entry);
    const targetPath = join(targetDir, entry);
    const stats = statSync(sourcePath);

    if (stats.isDirectory()) {
      copyRuntimeModules(sourcePath, targetPath);
      continue;
    }

    if (extname(entry) !== '.mjs') {
      continue;
    }

    copyModule(sourcePath, targetPath);
  }
}

copyRuntimeModules(sourceChunks, join(targetRoot, 'chunks', 'mermaid.esm.min'));

const copiedFiles = [];
function collectFiles(directory) {
  for (const entry of readdirSync(directory)) {
    const path = join(directory, entry);
    const stats = statSync(path);

    if (stats.isDirectory()) {
      collectFiles(path);
      continue;
    }

    copiedFiles.push(relative(root, path).replaceAll('\\', '/'));
  }
}
collectFiles(targetRoot);

// Check every local module reference in the generated graph, including lazy chunks.
for (const file of copiedFiles) {
  const path = join(root, file);
  const source = readFileSync(path, 'utf8');
  for (const specifier of localModuleSpecifiers(source)) {
    if (specifier.endsWith('.mjs') || !existsSync(resolve(dirname(path), specifier))) {
      throw new Error(`Unresolved Mermaid module in ${file}: ${specifier}`);
    }
  }
}

console.log(
  `Synced Mermaid ESM runtime: ${copiedFiles.length} files into assets/vendor/mermaid`
);

const temmlSource = join(root, 'node_modules', 'temml', 'dist', 'temml.min.js');
if (!existsSync(temmlSource)) {
  throw new Error('Temml runtime asset is unavailable. Run bun install --frozen-lockfile first.');
}
copyFileSync(temmlSource, join(root, 'assets', 'vendor', 'temml.min.js'));
console.log('Synced Temml runtime.');
