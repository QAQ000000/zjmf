const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const {parseArgs} = require('node:util');
const {inspectBaseline, flattenRoutes, sha256} = require('./webpack-inventory.cjs');

const BASELINE_TAG = 'laravel13-baseline-2026-11-29';
const repository = path.resolve(__dirname, '../../..');
const publicDirectory = path.join(repository, 'public');

async function selectBaseline({source, tag} = {}, callback) {
    if (source && tag) throw new Error('Use either --source or --tag');
    if (source) return callback(fs.realpathSync(source), null);

    const revision = execFileSync('git', ['rev-parse', '--verify', '--end-of-options', `${tag ?? BASELINE_TAG}^{commit}`],
        {cwd: repository, encoding: 'utf8'}).trim();
    const scratch = fs.mkdtempSync(path.join(os.tmpdir(), 'admin-baseline-'));
    const archive = path.join(scratch, 'baseline.tar');
    try {
        execFileSync('git', ['archive', '--format=tar', `--output=${archive}`, revision, '--', 'public/admin'],
            {cwd: repository});
        execFileSync('tar', ['-xf', archive, '-C', scratch]);
        return await callback(path.join(scratch, 'public/admin'), revision);
    } finally {
        fs.rmSync(scratch, {recursive: true, force: true});
    }
}

function canonicalPath(target) {
    if (fs.existsSync(target)) return fs.realpathSync(target);
    return path.join(canonicalPath(path.dirname(target)), path.basename(target));
}

function contains(directory, child) {
    const relative = path.relative(directory, child);
    return relative === '' || (!path.isAbsolute(relative) && relative.split(path.sep)[0] !== '..');
}

function assertOutputDirectory(output, source) {
    if (!output) throw new Error('Specify a temporary --output directory');
    const target = canonicalPath(path.resolve(output));
    const protectedDirectories = [canonicalPath(publicDirectory)];
    if (source) protectedDirectories.push(canonicalPath(path.resolve(source)));
    for (const directory of protectedDirectories) {
        if (contains(directory, target) || contains(target, directory)) {
            throw new Error(`Output must be separate from ${directory}`);
        }
    }
    if (fs.existsSync(target) && (!fs.statSync(target).isDirectory() || fs.readdirSync(target).length)) {
        throw new Error('Use an empty output directory');
    }
    return target;
}

function readFactory(directory, definition, files = new Map()) {
    if (!files.has(definition.file)) {
        files.set(definition.file, fs.readFileSync(path.join(directory, definition.file), 'utf8'));
    }
    const source = files.get(definition.file);
    const factory = source.slice(definition.range.start[2], definition.range.end[2]);
    if (sha256(factory) !== definition.factorySha256) {
        throw new Error(`Module ${definition.id} in ${definition.file} differs from its inventory fingerprint`);
    }
    return factory;
}

function routeTable(inventory) {
    const lines = [
        '# 后台 SPA 静态路由',
        '',
        `基线 \`${inventory.baseline ?? '本地输入目录'}\`。表格由 Router 工厂 \`a18c\` 生成。`,
        '',
        '| 路径 | 路由名 | 重定向 | 目标模块 | 运行时 JS |',
        '| --- | --- | --- | --- | --- |',
    ];
    for (const route of flattenRoutes(inventory.routes)) {
        const cells = [route.fullPath, route.name, route.redirect, route.moduleId];
        const chunks = (route.loadChunk ?? []).map(id => inventory.chunks[id]?.file ?? id);
        const files = new Set([...chunks, ...(route.moduleFiles ?? [])]);
        lines.push(`| ${cells.map(value => value ? `\`${value}\`` : '').join(' | ')} | ${[...files].join('<br>')} |`);
    }
    return lines.join('\n') + '\n';
}

async function extractFactories(directory, output, inventory) {
    const {minify} = require('terser');
    for (const definitions of Object.values(inventory.modules)) {
        for (const definition of definitions) {
            const original = readFactory(directory, definition);
            const filename = `${definition.registrationIndex}.${encodeURIComponent(definition.id)}.cjs`;
            const relative = path.posix.join('factories', path.posix.basename(definition.file, '.js'), filename);
            const target = path.join(output, relative);
            const code = await minify(`module.exports = ${original};`, {
                compress: false, mangle: false, format: {beautify: true, comments: 'all'},
            });
            fs.mkdirSync(path.dirname(target), {recursive: true});
            fs.writeFileSync(target, `// Source: ${definition.file}:${definition.range.start[0]}:${definition.range.start[1]}\n` +
                `// Factory SHA-256: ${definition.factorySha256}\n\n${code.code}\n`);
            definition.extractedFile = relative;
        }
    }
}

async function unpack(options) {
    await selectBaseline(options, async (directory, revision) => {
        const output = assertOutputDirectory(options.output, directory);
        const inventory = inspectBaseline(directory, revision);
        if (inventory.missing.length) throw new Error(`Missing referenced assets: ${inventory.missing.join(', ')}`);
        fs.mkdirSync(output, {recursive: true});
        if (options.factories) await extractFactories(directory, output, inventory);
        fs.writeFileSync(path.join(output, 'admin-webpack-inventory.json'), JSON.stringify(inventory, null, 2) + '\n');
        fs.writeFileSync(path.join(output, 'admin-routes.md'), routeTable(inventory));
        process.stdout.write(JSON.stringify(inventory.count, null, 2) + '\n');
    });
}

if (require.main === module) {
    const {values} = parseArgs({
        options: {
            source: {type: 'string'}, tag: {type: 'string'}, output: {type: 'string'}, factories: {type: 'boolean'},
        },
    });
    unpack(values).catch(error => {
        process.stderr.write(`${error.message}\n`);
        process.exitCode = 1;
    });
}

module.exports = {BASELINE_TAG, assertOutputDirectory, inspectBaseline, readFactory, selectBaseline};
