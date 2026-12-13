const fs = require('node:fs');
const path = require('node:path');

const markers = {
    '.js': /^[\t ]*\/\/ @include (\S+\.js)[\t ]*\r?\n/gm,
    '.html': /^[\t ]*<!-- @include (\S+\.html) -->[\t ]*\r?\n/gm,
};

function resolveSourcePart(directory, relative, sourceRoot = directory) {
    if (path.isAbsolute(relative)) throw new Error('Expected a relative source path in ' + directory);
    const filename = path.resolve(directory, relative);
    const outsideRoot = (root, file) => {
        const location = path.relative(root, file);
        return location === '..' || location.startsWith('..' + path.sep) || path.isAbsolute(location);
    };
    if (outsideRoot(sourceRoot, filename)) throw new Error('Source part is outside ' + sourceRoot + ': ' + relative);
    const actualRoot = fs.realpathSync(sourceRoot);
    const actualFile = fs.realpathSync(filename);
    if (outsideRoot(actualRoot, actualFile)) {
        throw new Error('Source part is outside ' + sourceRoot + ': ' + relative);
    }
    return filename;
}

function readSource(filename, onInclude = () => {}, ancestors = []) {
    filename = fs.realpathSync(filename);
    if (ancestors.includes(filename)) throw new Error('Circular source include in ' + filename);
    const extension = path.extname(filename);
    const patterns = extension === '.vue' ? Object.values(markers) : [markers[extension]].filter(Boolean);
    let source = fs.readFileSync(filename, 'utf8');
    for (const pattern of patterns) {
        source = source.replace(pattern, (_, relative) => {
            if (!relative.startsWith('./')) throw new Error('Expected a relative source include in ' + filename);
            const included = resolveSourcePart(path.dirname(filename), relative);
            onInclude(included);
            const content = readSource(included, onInclude, [...ancestors, filename]);
            return content.endsWith('\n') ? content : content + '\n';
        });
    }
    return source;
}

const manifestSections = ['modules', 'routes', 'styles'];

function readManifest(directory, onInclude = () => {}) {
    const readJson = filename => JSON.parse(fs.readFileSync(filename, 'utf8'));
    const manifest = readJson(path.join(directory, 'restore-manifest.json'));
    for (const section of manifestSections) {
        manifest[section] = manifest[section].flatMap(relative => {
            const filename = resolveSourcePart(directory, relative);
            onInclude(filename);
            const records = readJson(filename);
            if (!Array.isArray(records)) throw new Error('Expected an array in ' + filename);
            return records;
        });
    }
    return manifest;
}

function writeManifest(files, manifest) {
    const index = {...manifest};
    const encode = value => JSON.stringify(value, null, 2) + '\n';
    for (const section of manifestSections) {
        index[section] = [];
        let records = [];
        let lines = 2;
        const flush = () => {
            const name = `restore-manifest/${section}-${index[section].length + 1}.json`;
            index[section].push(name);
            files.set(name, encode(records));
            records = [];
            lines = 2;
        };
        for (const record of manifest[section]) {
            const recordLines = encode(record).split('\n').length - 1;
            if (records.length && lines + recordLines > 600) flush();
            records.push(record);
            lines += recordLines;
        }
        if (records.length) flush();
    }
    files.set('restore-manifest.json', encode(index));
}

module.exports = {readSource, readManifest, writeManifest, resolveSourcePart};
