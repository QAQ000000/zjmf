const postcss = require('postcss');
const selectorParser = require('postcss-selector-parser');
const {compileStyle} = require('@vue/component-compiler-utils');
const {parseComponent} = require('vue-template-compiler');
const fs = require('node:fs');
const path = require('node:path');
const {resolveSourcePart} = require('./source-files.cjs');

const scopePattern = /^data-v-[a-f0-9]{8}$/;
const embeddedScopePattern = /data-v-[a-f0-9]{8}\b/;
const scopedKeyframes = /^(.*)-(data-v-[a-f0-9]{8})$/;
const keyframeRule = /(?:^|-)keyframes$/;
const animationProperty = /^(?:-\w+-)?animation(?:-name)?$/;
const scopedContainers = new Set(['media', 'supports']);

function compact(css, scope) {
    const root = postcss.parse(css);
    root.raws.after = '';
    root.walk(node => {
        node.raws.before = (node.raws.before ?? '').trim();
        if (node.type === 'rule' || node.type === 'atrule') {
            node.raws.between = '';
            node.raws.after = '';
            node.raws.semicolon = false;
        } else if (node.type === 'decl') {
            node.raws.between = ':';
            if (node.important) node.raws.important = '!important';
        }
    });
    if (scope) {
        root.walkRules(rule => {
            if (!rule.selector.includes(`*[${scope}]`)) return;
            // The asset minifier omitted the universal in a scoped attribute-only compound.
            rule.selector = selectorParser(selectors => {
                selectors.walkUniversals(universal => {
                    const attribute = universal.next();
                    if (universal.namespace == null && attribute?.type === 'attribute' &&
                        attribute.attribute === scope && !attribute.operator) universal.remove();
                });
            }).processSync(rule.selector);
        });
    }
    return root.toString();
}

function compileScoped(content, scope, filename) {
    if (!scopePattern.test(scope)) throw new Error(`Invalid scoped CSS ID in ${filename}`);
    const result = compileStyle({source: content, filename, id: scope, scoped: true, trim: false});
    if (result.errors.length) throw new Error(result.errors.join('\n'));
    return compact(result.code, scope);
}

function compileStylesheet(blocks, filename) {
    return blocks.map(block => {
        switch (block.mode) {
            case 'compiled': return block.content;
            case 'scoped': return compileScoped(block.content, block.scope, filename);
            case 'global': return compact(block.content);
            default: throw new Error(`Unknown CSS block mode in ${filename}: ${block.mode}`);
        }
    }).join('');
}

function reverseSelector(source) {
    const scopes = new Set();
    const selector = selectorParser(selectors => {
        selectors.each(part => {
            const markers = [];
            part.walkAttributes(attribute => {
                if (!scopePattern.test(attribute.attribute)) return;
                if (attribute.parent !== part || attribute.operator || markers.length) {
                    throw new Error('Compound scoped selector requires its emitted form');
                }
                markers.push(attribute);
            });
            const marker = markers[0];
            scopes.add(marker?.attribute ?? null);
            if (!marker) return;

            const following = part.nodes.slice(part.index(marker) + 1);
            const combinator = following.find(node => node.type === 'combinator');
            const deep = selectorParser.pseudo({value: '::v-deep'});
            if (part.nodes.length === 1) {
                marker.replaceWith(deep);
            } else {
                if (combinator) part.insertBefore(combinator, deep);
                if (marker.prev()?.type === 'combinator') {
                    marker.replaceWith(selectorParser.universal({value: '*'}));
                } else {
                    marker.remove();
                }
            }
        });
    }).processSync(source);
    if (scopes.size > 1) throw new Error('Selector list merged across scopes');
    return {selector, scope: [...scopes][0] ?? null};
}

function reverseRule(node) {
    const copy = node.clone();
    if (copy.type === 'rule') {
        const {selector, scope} = reverseSelector(copy.selector);
        copy.selector = selector;
        return {node: copy, scope};
    }
    if (copy.type !== 'atrule') return {node: copy, scope: null};
    if (keyframeRule.test(copy.name)) {
        return {node: copy, scope: copy.params.match(scopedKeyframes)?.[2] ?? null};
    }
    if (scopedContainers.has(copy.name)) {
        const children = (copy.nodes ?? []).map(reverseRule);
        const scopes = new Set(children.filter(child => child.node.type !== 'comment').map(child => child.scope));
        if (scopes.size > 1) throw new Error(`@${copy.name} combines global or different scoped rules`);
        copy.removeAll();
        copy.append(children.map(child => child.node));
        return {node: copy, scope: [...scopes][0] ?? null};
    }
    if (embeddedScopePattern.test(copy.toString())) {
        throw new Error(`Scoped rules inside @${copy.name} require their emitted form`);
    }
    return {node: copy, scope: null};
}

function reverseAnimations(root, scope) {
    const compiledNames = new Map();
    root.walkAtRules(keyframeRule, rule => {
        const match = rule.params.match(scopedKeyframes);
        if (match?.[2] !== scope) return;
        compiledNames.set(rule.params, match[1]);
        rule.params = match[1];
    });
    if (!compiledNames.size) return;
    root.walkDecls(animationProperty, decl => {
        decl.value = decl.value.replace(/[^\s,]+/g, token => compiledNames.get(token) ?? token);
    });
}

function readable(root) {
    root.raws.after = '';
    function indent(container, depth) {
        const line = '  '.repeat(depth);
        for (const [index, node] of container.nodes.entries()) {
            const spacing = depth || index ? `\n${line}` : '';
            node.raws.before = spacing + (node.raws.before ?? '').trim();
            if (node.type === 'decl') {
                node.raws.between = ': ';
                if (node.important) node.raws.important = ' !important';
            }
            if (node.nodes) {
                node.raws.between = ' ';
                node.raws.after = `\n${line}`;
                node.raws.semicolon = true;
                indent(node, depth + 1);
            }
        }
    }
    indent(root, 0);
    return root.toString();
}

function restoredBlock(nodes, filename) {
    const scope = nodes[0].scope;
    const root = postcss.root({nodes: nodes.map(entry => entry.node.clone())});
    if (scope) reverseAnimations(root, scope);
    const block = {mode: scope ? 'scoped' : 'global', scope, content: readable(root)};
    return compileStylesheet([block], filename) === nodes.map(entry => entry.raw).join('') ? block : null;
}

function recoverStylesheet(css, filename) {
    const pending = [];
    const blocks = [];
    const preserve = (content, reason) => blocks.push({mode: 'compiled', scope: null, content, reason});
    function flush() {
        if (!pending.length) return;
        const block = restoredBlock(pending, filename);
        if (block) {
            blocks.push(block);
        } else {
            for (const entry of pending) {
                const single = restoredBlock([entry], filename);
                if (single) blocks.push(single);
                else preserve(entry.raw, 'Stylesheet rule did not round trip byte-for-byte');
            }
        }
        pending.length = 0;
    }
    let position = 0;
    for (const node of postcss.parse(css, {from: filename}).nodes) {
        const raw = css.slice(position, node.source.end.offset);
        position = node.source.end.offset;
        if (node.type === 'comment' && node.raws.before) {
            flush();
            preserve(raw, 'Original stylesheet comment spacing');
            continue;
        }
        let restored;
        try {
            restored = reverseRule(node);
        } catch (error) {
            flush();
            preserve(raw, error.message);
            continue;
        }
        if (pending.length && pending[0].scope !== restored.scope) flush();
        pending.push({...restored, raw});
    }
    flush();
    if (position !== css.length) preserve(css.slice(position), 'Original stylesheet ending');
    if (compileStylesheet(blocks, filename) !== css) {
        throw new Error(`Recovered stylesheet differs from the emitted CSS in ${filename}`);
    }
    return blocks;
}

function writeStyleSource(blocks) {
    return blocks.map(block => {
        let attributes = '';
        if (block.mode === 'scoped') attributes = ` scoped data-scope="${block.scope}"`;
        if (block.mode === 'compiled') {
            const reason = block.reason.replace(/[&<>"]/g, char =>
                ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'})[char]
            );
            attributes = ` data-compiled="${reason}"`;
        }
        return `<style${attributes}>\n${block.content}\n</style>\n`;
    }).join('\n');
}

function parseStyleSource(source, filename, sourceRoot, onInclude = () => {}) {
    return parseComponent(source, {deindent: false}).styles.map(style => {
        const reason = style.attrs['data-compiled'];
        const scope = style.attrs['data-scope'] ?? null;
        let content = style.content;
        if (style.src) {
            const included = resolveSourcePart(path.dirname(filename), style.src, sourceRoot);
            onInclude(included);
            content = fs.readFileSync(included, 'utf8');
        }
        content = content.replace(/^\n|\n$/g, '');
        if (typeof reason === 'string') return {mode: 'compiled', scope: null, content, reason};
        return {mode: style.scoped ? 'scoped' : 'global', scope, content};
    });
}

module.exports = {compileStylesheet, recoverStylesheet, writeStyleSource, parseStyleSource};
