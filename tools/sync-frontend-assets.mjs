import {
  copyFileSync,
  existsSync,
  mkdirSync,
  readdirSync,
  rmSync,
  statSync,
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
copyFileSync(sourceEntry, join(targetRoot, entryName));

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

    copyFileSync(sourcePath, targetPath);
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

console.log(
  `Synced Mermaid ESM runtime: ${copiedFiles.length} files into assets/vendor/mermaid`
);

const temmlSource = join(root, 'node_modules', 'temml', 'dist', 'temml.min.js');
if (!existsSync(temmlSource)) {
  throw new Error('Temml runtime asset is unavailable. Run bun install --frozen-lockfile first.');
}
copyFileSync(temmlSource, join(root, 'assets', 'vendor', 'temml.min.js'));
console.log('Synced Temml runtime.');
