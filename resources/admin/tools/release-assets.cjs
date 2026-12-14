const fs = require('node:fs');
const path = require('node:path');
const {tokenizer} = require('acorn');
const postcss = require('postcss');
const {sha256} = require('./webpack-inventory.cjs');

const editorRoot = 'hugerte';
const mediaRoots = ['fonts', 'img', 'media'];
const protectedRoots = ['config.js', 'lang', 'country', 'tinymce', 'themes', 'favicon.ico'];

function assetPath(directory, file) {
    if (typeof file !== 'string' || file.includes('\\') || file.includes('\0') ||
        file.split('/').some(segment => !segment || segment === '.' || segment === '..')) {
        throw new Error('Invalid asset path ' + JSON.stringify(file));
    }
    return path.join(directory, file);
}

function snapshot(directory, files) {
    return Object.fromEntries([...new Set(files)].sort().map(file => {
        const filename = assetPath(directory, file);
        if (!fs.statSync(filename).isFile()) throw new Error('Expected a file at ' + filename);
        return [file, sha256(fs.readFileSync(filename))];
    }));
}

function bundlePaths(inventory) {
    return [...new Set([
        ...inventory.initialAssets.map(asset => asset.file),
        ...Object.values(inventory.chunks).flatMap(chunk => chunk.css ? [chunk.file, chunk.css] : [chunk.file]),
    ])].sort();
}

function pathsInRoot(directory, root) {
    const filename = assetPath(directory, root);
    const info = fs.lstatSync(filename, {throwIfNoEntry: false});
    if (!info) return [];
    if (!info.isDirectory()) return [root];
    const entries = fs.readdirSync(filename, {recursive: true, withFileTypes: true});
    return entries.filter(entry => !entry.isDirectory()).map(entry =>
        path.relative(directory, path.join(entry.parentPath, entry.name)).split(path.sep).join('/')
    ).sort();
}

function referencedPaths(directory, inventory) {
    const paths = new Set();
    for (const file of bundlePaths(inventory)) {
        const source = fs.readFileSync(assetPath(directory, file), 'utf8');
        if (file.endsWith('.js')) {
            for (const token of tokenizer(source, {ecmaVersion: 'latest'})) {
                if (token.type.label === 'string' && /^(?:\.\/)?(?:img|fonts|media|lang|country|tinymce|themes)\//.test(token.value)) {
                    paths.add(path.posix.normalize(token.value.split(/[?#]/, 1)[0]));
                }
            }
            continue;
        }
        postcss.parse(source, {from: file}).walkDecls(declaration => {
            for (const match of declaration.value.matchAll(/url\(\s*(?:"([^"]*)"|'([^']*)'|([^\s)]*))\s*\)/gi)) {
                const url = match[1] ?? match[2] ?? match[3];
                if (!url || /^(?:[a-z]+:|#|\/)/i.test(url)) continue;
                paths.add(path.posix.join(path.posix.dirname(file), url.split(/[?#]/, 1)[0]));
            }
        });
    }
    return [...paths].filter(file => /\.[a-z0-9]+$/i.test(file)).sort();
}

function expectedFiles(directory, inventory) {
    const assets = bundlePaths(inventory);
    const referenced = referencedPaths(directory, inventory);
    const media = mediaRoots.flatMap(root => pathsInRoot(directory, root));
    const html = fs.readFileSync(assetPath(directory, 'index.html'), 'utf8');
    const editorScript = html.match(/<script src="(hugerte\/\d+\.\d+\.\d+\/hugerte\.min\.js)"><\/script>/)?.[1];
    const editor = editorScript ? pathsInRoot(directory, path.posix.dirname(editorScript)) : [];
    if (editorScript && !editor.includes(editorScript)) throw new Error('Missing editor runtime: ' + editorScript);
    const mutable = file => [...mediaRoots, editorRoot].some(root => file.startsWith(root + '/'));
    return {
        managed: [...new Set([...assets, ...media, ...editor, ...referenced.filter(mutable)])].sort(),
        protected: [...new Set([
            ...protectedRoots.flatMap(root => pathsInRoot(directory, root)),
            ...referenced.filter(file => !mutable(file)),
        ])].sort(),
        referenced,
        editor,
    };
}

module.exports = {assetPath, bundlePaths, editorRoot, expectedFiles, pathsInRoot, protectedRoots, referencedPaths, snapshot};
