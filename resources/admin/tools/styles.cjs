const postcss = require('postcss');
const selectorParser = require('postcss-selector-parser');
const {compileStyle} = require('@vue/component-compiler-utils');

function compact(css) {
    const root = postcss.parse(css);
    root.raws.after = '';
    root.walk(node => {
        node.raws.before = '';
        if (node.type === 'rule' || node.type === 'atrule') {
            node.raws.between = '';
            node.raws.after = '';
            node.raws.semicolon = false;
        } else if (node.type === 'decl') {
            node.raws.between = ':';
            if (node.important) node.raws.important = '!important';
        }
    });
    return root.toString();
}

function compileStyles(styles, scope, filename) {
    return compact(styles.map(style => {
        if (!style.scoped) return style.content;
        if (!scope) throw new Error(`Scoped CSS without a scope ID in ${filename}`);
        const result = compileStyle({source: style.content, filename, id: scope, scoped: true, trim: false});
        if (result.errors.length) throw new Error(result.errors.join('\n'));
        return result.code;
    }).join('\n'));
}

function recoverStyles(css, scope, filename) {
    const blocks = [];
    for (const rule of postcss.parse(css).nodes) {
        if (rule.type !== 'rule') throw new Error(`Review CSS at-rule or comment before recovering ${filename}`);
        const scopedSelectors = [];
        rule.selector = selectorParser(selectors => {
            selectors.each(selector => {
                const matches = selector.nodes.filter(node =>
                    node.type === 'attribute' && node.attribute === scope && !node.operator
                );
                if (matches.length > 1) throw new Error(`Repeated scope on selector in ${filename}`);
                scopedSelectors.push(matches.length === 1);
                if (matches.length === 0) return;
                const marker = matches[0];
                if (marker === selector.nodes[0] && marker.next()?.type === 'combinator') {
                    marker.replaceWith(selectorParser.pseudo({value: '::v-deep'}));
                } else {
                    marker.remove();
                }
            });
        }).processSync(rule.selector);
        const scoped = scopedSelectors[0];
        if (scopedSelectors.some(value => value !== scoped)) {
            throw new Error(`Mixed scoped selector list in ${filename}`);
        }
        if (blocks.at(-1)?.scoped !== scoped) blocks.push({scoped, content: ''});
        const declarations = rule.nodes.map(node => `  ${node.prop}: ${node.value}${node.important ? ' !important' : ''};`);
        blocks.at(-1).content += `${rule.selector} {\n${declarations.join('\n')}\n}\n`;
    }
    if (compileStyles(blocks, scope, filename) !== compact(css)) {
        throw new Error(`Scoped CSS does not round trip for ${filename}`);
    }
    return blocks;
}

module.exports = {compileStyles, recoverStyles};
