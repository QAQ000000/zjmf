const {execFileSync} = require('node:child_process');
const {existsSync, readFileSync, lstatSync, writeFileSync} = require('node:fs');
const path = require('node:path');
const {parseArgs} = require('node:util');
function adminDependency(name) {
    try {
        return require(`../resources/admin/node_modules/${name}`);
    } catch (error) {
        if (error.code !== 'MODULE_NOT_FOUND') throw error;
        console.error(`Missing admin dependency ${name}. Run (cd resources/admin && npm ci --ignore-scripts).`);
        process.exit(2);
    }
}

const {tokenizer} = adminDependency('acorn');
const {parse} = adminDependency('@babel/parser');
const {default: traverse} = adminDependency('@babel/traverse');
const {compile, parseComponent} = adminDependency('vue-template-compiler');

const repo = path.resolve(__dirname, '..');
const baselinePath = path.join(__dirname, 'source-regression-baseline.json');
const roots = ['app', 'resources/admin/src'];
const phpSource = /^app\/.+\.php$/;
const adminSource = /^resources\/admin\/src\/.+\.(?:[cm]?js|jsx|ts|tsx|vue|html)$/;
const legacyRuntime = 'regeneratorRuntime';
const buffer = 64 * 1024 * 1024;

function git(cwd, ...args) {
    return execFileSync('git', args, {cwd, encoding: 'utf8', maxBuffer: buffer});
}

function jsFindings(file, source) {
    if (!source.includes(legacyRuntime) && !source.includes('\\u')) return [];
    const findings = [];
    const extension = path.extname(file);
    const scan = (code, startLine = 1) => {
        const report = line => findings.push({key: legacyRuntime, line: startLine + line - 1,
            message: 'Use native async functions or generators in place of regeneratorRuntime.'});
        const plugins = ['jsx', 'decorators-legacy'];
        if (['.ts', '.tsx'].includes(extension)) plugins.push('typescript');
        let ast;
        try {
            ast = parse(code, {sourceType: 'unambiguous', plugins});
        } catch {
            // Restored files can contain partial expressions joined by the admin build.
            const tokens = [...tokenizer(code, {ecmaVersion: 'latest', locations: true})];
            for (const [index, token] of tokens.entries()) {
                if (token.value === legacyRuntime && (token.type.label === 'name'
                    || (token.type.label === 'string' && tokens[index - 1]?.type.label === '['))) {
                    report(token.loc.start.line);
                }
            }
            return;
        }
        traverse(ast, {
            enter({node, parent}) {
                if ((node.name ?? node.value) !== legacyRuntime) return;
                const property = node.type === 'StringLiteral'
                    && ['MemberExpression', 'OptionalMemberExpression'].includes(parent.type) && parent.property === node;
                if (property || node.type === 'Identifier') report(node.loc.start.line);
            },
        });
    };
    const lineAt = offset => source.slice(0, offset).split('\n').length;

    if (extension === '.vue') {
        const {script, template, customBlocks} = parseComponent(source, {deindent: false});
        if (script) scan(script.content, lineAt(script.start));
        for (const block of [template, ...customBlocks.filter(block => block.type === 'legacy-template')].filter(Boolean)) {
            const {render, staticRenderFns} = compile(block.content);
            for (const code of [render, ...staticRenderFns]) {
                // Render code has no source mapping. Report the template's starting line.
                scan(`function render() { ${code} }`, lineAt(block.start));
            }
        }
    } else if (extension === '.html') {
        for (const match of source.matchAll(/<script\b[^>]*>([\s\S]*?)<\/script\s*>/gi)) {
            scan(match[1], lineAt(match.index + match[0].indexOf('>') + 1));
        }
    } else {
        scan(source);
    }
    return findings;
}

function phpFindings(sources) {
    if (!Object.keys(sources).length) return {};
    if (!existsSync(path.join(repo, 'vendor/autoload.php'))) throw new Error('Run composer install with development dependencies.');
    const local = '/www/server/php/84/bin/php';
    const php = process.env.APP_PHP || (existsSync(local) ? local : 'php');
    const result = execFileSync(php, ['-d', 'opcache.enable_cli=0', '-d', 'opcache.jit=0',
        path.join(repo, 'scripts/check-bcmath-source.php')], {
        input: JSON.stringify(sources), encoding: 'utf8', maxBuffer: buffer,
    });
    return JSON.parse(result);
}

function scan(cwd) {
    const listed = git(cwd, 'ls-files', '--cached', '--others', '--exclude-standard', '-z', '--', ...roots);
    const files = [...new Set(listed.split('\0'))].filter(file => phpSource.test(file) || adminSource.test(file)).sort();
    const php = {};
    const found = {};
    for (const file of files) {
        const absolute = path.join(cwd, file);
        if (!lstatSync(absolute, {throwIfNoEntry: false})?.isFile()) continue;
        const source = readFileSync(absolute, 'utf8');
        if (phpSource.test(file)) php[file] = source;
        else {
            try {
                found[file] = jsFindings(file, source);
            } catch (error) {
                throw new Error(`${file}: ${error.message}`, {cause: error});
            }
        }
    }
    return {...found, ...phpFindings(php)};
}

function counts(findings) {
    const result = {};
    for (const {key} of findings) {
        if (key !== null) result[key] = (result[key] || 0) + 1;
    }
    return Object.fromEntries(Object.entries(result).sort());
}

function check(cwd, baseline, update = false) {
    const found = scan(cwd);
    const next = {};
    let failed = false;

    for (const file of Object.keys(found).sort()) {
        const remaining = {...baseline[file]};
        for (const {key, line, message} of found[file]) {
            if (key !== null && remaining[key] > 0) remaining[key]--;
            else {
                console.error(`${file}:${line}: ${message}`);
                failed = true;
            }
        }
        const active = counts(found[file]);
        if (Object.keys(active).length) next[file] = active;
    }

    if (failed) return 1;
    if (update) {
        const lines = Object.entries(next).map(([file, entry]) => `  ${JSON.stringify(file)}: ${JSON.stringify(entry)}`);
        writeFileSync(baselinePath, `{\n${lines.join(',\n')}\n}\n`);
    }
    console.log('Source regression check passed.');
    return 0;
}

if (require.main === module) {
    try {
        const {values} = parseArgs({options: {'update-baseline': {type: 'boolean'}}});
        const baseline = JSON.parse(readFileSync(baselinePath, 'utf8'));
        process.exitCode = check(repo, baseline, values['update-baseline']);
    } catch (error) {
        console.error(error.message);
        process.exitCode = 1;
    }
}

module.exports = {check, scan, counts};
