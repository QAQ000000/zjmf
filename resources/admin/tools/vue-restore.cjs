const {parse} = require('acorn');
const {generate} = require('astring');
const vueCompiler = require('vue-template-compiler');
const transpileTemplate = require('vue-template-es2015-compiler');

class UnsupportedRender extends Error {}

function unsupported(message) {
    throw new UnsupportedRender(message);
}

function parseExpression(source) {
    return parse(`(${source})`, {ecmaVersion: 'latest'}).body[0].expression;
}

function visit(node, callback) {
    if (!node || typeof node !== 'object') return;
    if (node.type) callback(node);
    for (const child of Object.values(node)) {
        if (Array.isArray(child)) child.forEach(item => visit(item, callback));
        else if (child?.type) visit(child, callback);
    }
}

function propertyName(property) {
    if (property.type !== 'Property' || property.computed || property.kind !== 'init') {
        unsupported('Computed or spread VNode data key');
    }
    return property.key.type === 'Identifier' ? property.key.name : property.key.value;
}

function properties(node) {
    if (node.type !== 'ObjectExpression') unsupported('VNode data requires an object literal');
    return new Map(node.properties.map(property => [propertyName(property), property.value]));
}

function memberName(node) {
    if (node?.type !== 'MemberExpression') return null;
    if (!node.computed) return node.property.name;
    return node.property.type === 'Literal' ? node.property.value : null;
}

const vue = {type: 'Identifier', name: '__vueContext'};
const h = {type: 'Identifier', name: '__vueCreateElement'};

function rewrite(node, aliases, options = {}) {
    if (!node || typeof node !== 'object') return node;
    if (Array.isArray(node)) return node.map(item => rewrite(item, aliases, options));
    if (node.type === 'ThisExpression') return options.preserveThis ? node : vue;
    if (node.type === 'Identifier') return aliases.get(node.name) ?? node;
    if (options.template && node.type === 'UnaryExpression' &&
        node.operator === '!' && node.argument.type === 'Literal') {
        return {type: 'Literal', value: !node.argument.value};
    }
    if (node.type === 'MemberExpression') {
        const object = rewrite(node.object, aliases, options);
        if (options.template && object === vue && !node.computed) return node.property;
        return {...node, object, property: node.computed ? rewrite(node.property, aliases, options) : node.property};
    }
    if (node.type === 'Property') {
        return {
            ...node,
            key: node.computed ? rewrite(node.key, aliases, options) : node.key,
            value: rewrite(node.value, aliases, options)
        };
    }
    if (node.type === 'FunctionExpression' || node.type === 'ArrowFunctionExpression') {
        const inner = new Map(aliases);
        for (const parameter of node.params) visit(parameter, part => {
            if (part.type === 'Identifier') inner.delete(part.name);
        });
        node.body.body?.forEach(statement => {
            if (statement.type === 'VariableDeclaration') {
                statement.declarations.forEach(declaration => inner.delete(declaration.id.name));
            }
        });
        return {...node, body: rewrite(node.body, inner, {...options, preserveThis: true})};
    }
    return Object.fromEntries(Object.entries(node).map(([key, value]) => [key, rewrite(value, aliases, options)]));
}

function isVueMember(node, name) {
    return node?.object === vue && memberName(node) === name;
}

function renderBody(fn, functional = false) {
    if (fn.type !== 'FunctionExpression' || fn.params.length !== (functional ? 2 : 0) ||
        fn.params.some(param => param.type !== 'Identifier') || fn.body.type !== 'BlockStatement') {
        unsupported('Unexpected Vue render parameters');
    }
    const aliases = new Map(functional ? [[fn.params[0].name, h], [fn.params[1].name, vue]] : []);
    const statements = fn.body.body;
    for (const statement of statements.slice(0, -1)) {
        if (statement.type !== 'VariableDeclaration') unsupported('Unexpected render prelude');
        for (const {id, init} of statement.declarations) {
            if (id.type !== 'Identifier') unsupported('Render prelude uses a binding pattern');
            const value = rewrite(init, aliases, {preserveThis: functional});
            if (value === vue || isVueMember(value, '$createElement') || functional && isVueMember(value, '_c')) {
                aliases.set(id.name, value === vue ? vue : h);
            } else if (value?.operator === '||' && memberName(value.left) === '_c' &&
                isVueMember(value.left.object, '_self') && value.right === h) {
                aliases.set(id.name, h);
            } else {
                unsupported('Render prelude uses a local calculation');
            }
        }
    }
    const returned = statements.at(-1);
    if (returned?.type !== 'ReturnStatement') unsupported('Missing render return statement');
    return rewrite(returned.argument, aliases, {preserveThis: functional});
}

const htmlText = text => text.replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;');
function attr(name, value) {
    const escaped = htmlText(String(value));
    return escaped.includes('"') && !escaped.includes("'") ?
        ` ${name}='${escaped}'` : ` ${name}="${escaped.replaceAll('"', '&quot;')}"`;
}
const boolean = value => value?.type === 'Literal' && typeof value.value === 'boolean' ||
    value?.type === 'UnaryExpression' && value.operator === '!' && value.argument.type === 'Literal';
const booleanValue = node => node?.type === 'UnaryExpression' ? !node.argument.value : node?.value;
const isUndefined = node => node?.type === 'UnaryExpression' && node.operator === 'void' &&
    node.argument.type === 'Literal';
const isEmpty = node => node?.type === 'CallExpression' && isVueMember(node.callee, '_e') && !node.arguments.length;
const isCall = (node, helper) => node?.type === 'CallExpression' && isVueMember(node.callee, helper);
const identifier = name => ({type: 'Identifier', name});
const unary = argument => ({type: 'UnaryExpression', operator: '!', argument, prefix: true});

function expression(node, aliases = new Map()) {
    // Preserve a reference to the render context until member access can become a template identifier.
    const context = new Map(aliases);
    context.set(vue.name, vue);
    return generate(rewrite(node, context, {template: true}), {lineEnd: ' '}).trim();
}

function expressionSource(node, original) {
    const recovered = expression(node);
    if (typeof original === 'string') {
        try {
            if (JSON.stringify(signature(parseExpression(recovered))) ===
                JSON.stringify(signature(parseExpression(original)))) return original;
        } catch (error) {
            if (!(error instanceof SyntaxError || error instanceof UnsupportedRender)) throw error;
        }
    }
    return recovered;
}

function matchBindingNames(compiled, original, available, hints) {
    if (Array.isArray(compiled) && Array.isArray(original)) {
        if (compiled[0] === 'Identifier' && original[0] === 'Identifier' && available.has(compiled[1])) {
            if (hints.has(compiled[1]) && hints.get(compiled[1]) !== original[1]) return false;
            hints.set(compiled[1], original[1]);
            return true;
        }
        return compiled.length === original.length &&
            compiled.every((value, index) => matchBindingNames(value, original[index], available, hints));
    }
    if (compiled && original && typeof compiled === 'object' && typeof original === 'object') {
        const keys = Object.keys(compiled);
        return keys.length === Object.keys(original).length && keys.every(key =>
            Object.hasOwn(original, key) && matchBindingNames(compiled[key], original[key], available, hints));
    }
    return compiled === original;
}

function recoverBindingNames(node, bindings) {
    const names = new Map();
    function collect(current, available) {
        if (!current || typeof current !== 'object' || !available.size) return;
        if (Array.isArray(current)) {
            current.forEach(child => collect(child, available));
            return;
        }
        if (current.type === 'FunctionExpression' || current.type === 'ArrowFunctionExpression') {
            const inner = new Set(available);
            for (const param of current.params) visit(param, part => {
                if (part.type === 'Identifier') inner.delete(part.name);
            });
            current.body.body?.forEach(statement => {
                if (statement.type === 'VariableDeclaration') {
                    statement.declarations.forEach(declaration => inner.delete(declaration.id.name));
                }
            });
            collect(current.body, inner);
            return;
        }
        if (current.type === 'ObjectExpression') {
            const field = name => current.properties.find(property =>
                property.type === 'Property' && !property.computed &&
                (property.key.name ?? property.key.value) === name)?.value;
            const text = field('expression')?.value;
            const value = field('value');
            if (value && typeof text === 'string' && (field('callback') || field('rawName'))) {
                try {
                    const compiled = signature(parseExpression(expression(value)));
                    const original = signature(parseExpression(text));
                    const hints = new Map();
                    if (matchBindingNames(compiled, original, available, hints)) {
                        for (const [name, alias] of hints) {
                            const previous = names.get(name) ?? alias;
                            names.set(name, previous === alias ? previous : '');
                        }
                    }
                } catch (error) {
                    if (!(error instanceof SyntaxError || error instanceof UnsupportedRender)) throw error;
                }
            }
        }
        Object.values(current).forEach(child => collect(child, available));
    }
    collect(node, new Set(bindings));
    return new Map([...names].filter(([name, alias]) =>
        alias && alias !== name && !bindings.includes(alias) &&
        [...names.values()].filter(value => value === alias).length === 1
    ).map(([name, alias]) => [name, identifier(alias)]));
}

function textTemplate(value) {
    if (value.type === 'Literal' && typeof value.value === 'string' && !value.value.includes('{{')) {
        if (/^\s+$/.test(value.value)) {
            return Array.from(value.value, character => `&#${character.codePointAt(0)};`).join('');
        }
        return htmlText(value.value);
    }
    if (isCall(value, '_s') && value.arguments.length === 1) {
        return `{{ ${htmlText(expression(value.arguments[0]))} }}`;
    }
    if (value.type === 'BinaryExpression' && value.operator === '+') {
        return textTemplate(value.left) + textTemplate(value.right);
    }
    unsupported('Text interpolation cannot be inverted');
}

const voidElements = new Set(['area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'param', 'source', 'track', 'wbr']);

function formatTemplate(template) {
    const root = {children: []};
    const stack = [root];
    for (const token of template.match(/<!--.*?-->|<\/?[\w:-]+[^>]*>|[^<]+/g) ?? []) {
        const parent = stack.at(-1);
        if (token.startsWith('<!--')) {
            parent.children.push(token);
        } else if (token.startsWith('</')) {
            stack.pop().close = token;
        } else if (token.startsWith('<')) {
            const tag = /^<([\w:-]+)/.exec(token)[1];
            const element = {open: token, close: '', children: []};
            parent.children.push(element);
            if (!voidElements.has(tag)) stack.push(element);
        } else {
            parent.children.push(token);
        }
    }
    const inline = item => typeof item === 'string' ? item :
        item.open + item.children.map(inline).join('') + item.close;
    function indent(node, depth) {
        const prefix = '  '.repeat(depth);
        if (!node.children.length || node.children.some(child => typeof child === 'string')) {
            return prefix + inline(node);
        }
        return [
            prefix + node.open,
            ...node.children.map(child => indent(child, depth + 1)),
            prefix + node.close
        ].join('\n');
    }
    return root.children.every(child => typeof child !== 'string')
        ? root.children.map(child => indent(child, 0)).join('\n')
        : template;
}

function eventModifiers(raw, native) {
    const modifiers = [];
    const prefixes = {'&': 'passive', '~': 'once', '!': 'capture'};
    while (Object.hasOwn(prefixes, raw[0])) {
        modifiers.push(prefixes[raw[0]]);
        raw = raw.slice(1);
    }
    modifiers.sort((left, right) => ['capture', 'once', 'passive'].indexOf(left) - ['capture', 'once', 'passive'].indexOf(right));
    if (native) modifiers.push('native');
    return {event: raw, modifiers};
}

function handlerValue(fn) {
    if (fn.type !== 'FunctionExpression') return {value: expression(fn), modifiers: []};
    const statements = fn.body.body;
    const returnValue = statements.length === 1 && statements[0].type === 'ReturnStatement' ? statements[0].argument : null;
    const parameter = fn.params.length === 1 && fn.params[0].type === 'Identifier' ? fn.params[0] : null;
    const guards = returnValue?.type === 'ConditionalExpression' && returnValue.consequent.value === null ?
        returnValue.test : null;
    const keyGuard = guards?.operator === '&&' && isCall(guards.right, '_k') ? guards.right : null;
    const handler = returnValue?.alternate;
    if (parameter && keyGuard && handler?.type === 'CallExpression') {
        const key = keyGuard.arguments[1];
        if (key?.type === 'Literal' && typeof key.value === 'string') {
            const name = handler.arguments.length === 1 && handler.arguments[0].name === parameter.name
                ? expression(handler.callee)
                : expression(handler, new Map([[parameter.name, identifier('$event')]]));
            return {value: name, modifiers: [key.value]};
        }
    }
    if (parameter && returnValue?.type === 'CallExpression') {
        return {value: expression(returnValue, new Map([[parameter.name, identifier('$event')]])), modifiers: []};
    }
    if (parameter && statements.length === 1 && statements[0].type === 'ExpressionStatement' &&
        statements[0].expression.type !== 'CallExpression') {
        return {value: expression(statements[0].expression, new Map([[parameter.name, identifier('$event')]])), modifiers: []};
    }
    return {value: expression(fn), modifiers: []};
}

function slotTemplate(node, renderNodes) {
    const [, context, dynamic] = node.arguments ?? [];
    const forceUpdate = node.arguments?.length === 3 && context?.value === null && boolean(dynamic) && booleanValue(dynamic);
    if (!isCall(node, '_u') || node.arguments[0]?.type !== 'ArrayExpression' ||
        (node.arguments.length !== 1 && !forceUpdate && !slotHashNode(node))) {
        unsupported('Conditional or forwarded scoped slot');
    }
    return node.arguments[0].elements.map(slot => {
        const data = properties(slot);
        const key = data.get('key');
        const fn = data.get('fn');
        if (key?.type !== 'Literal' || fn?.type !== 'FunctionExpression' ||
            fn.params.length > 1 || fn.params.some(param => param.type !== 'Identifier')) {
            unsupported('Scoped slot uses an unsupported binding');
        }
        const argument = fn.params[0]?.name;
        const statements = fn.body.body;
        const returned = statements.at(-1);
        if (returned?.type !== 'ReturnStatement') unsupported('Scoped slot has no return value');
        if (!argument && data.has('proxy') && booleanValue(data.get('proxy')) && statements.length === 1 &&
            typeof key.value === 'string' && /^[\w:-]+$/.test(key.value)) {
            return `<template v-slot:${key.value}>${renderNodes(returned.argument)}</template>`;
        }
        if (!argument || data.has('proxy')) unsupported('Scoped slot uses an unsupported binding');
        const fields = [];
        for (const statement of statements.slice(0, -1)) {
            if (statement.type === 'ExpressionStatement' && statement.expression.object?.name === argument &&
                memberName(statement.expression) !== null && !statement.expression.computed) {
                fields.push([statement.expression.property.name, `__slotField${fields.length}`]);
                continue;
            }
            if (statement.type !== 'VariableDeclaration') unsupported('Scoped slot callback has statements');
            for (const {id, init} of statement.declarations) {
                if (id.type !== 'Identifier' || init?.object?.name !== argument || init.computed) {
                    unsupported('Scoped slot callback has a local calculation');
                }
                fields.push([init.property.name, id.name]);
            }
        }
        const aliases = recoverBindingNames(returned.argument, fields.length ? fields.map(([, name]) => name) : [argument]);
        const scope = fields.length
            ? `{ ${fields.map(([key, name]) => `${key}: ${aliases.get(name)?.name ?? name}`).join(', ')} }`
            : aliases.get(argument)?.name ?? argument;
        const slotName = key.value === 'default' ? '' : attr('slot', key.value);
        const attributes = slotName + attr('slot-scope', scope);
        const content = rewrite(returned.argument, aliases);
        if (isUndefined(content)) return `<template${attributes}></template>`;
        if (content.type === 'ConditionalExpression' && (isUndefined(content.alternate) || isUndefined(content.consequent))) {
            const inverted = isUndefined(content.consequent);
            const condition = inverted ? unary(content.test) : content.test;
            const active = inverted ? content.alternate : content.consequent;
            return `<template${attributes + attr('v-if', expression(condition))}>${renderNodes(active)}</template>`;
        }
        if (content.type !== 'ArrayExpression') return renderNodes(content, attributes);
        return `<template${attributes}>${renderNodes(content)}</template>`;
    }).join('');
}

function renderTemplate(program, staticPrograms, options) {
    const {requireName, assets = {}} = options;
    const imports = new Map();
    const staticOnStack = new Set();

    function element(node, attributes) {
        const [tag, wrapped, childNodes] = createArguments(node);
        if (tag.type !== 'Literal' || typeof tag.value !== 'string' || !/^[\w:-]+$/.test(tag.value)) {
            unsupported('Dynamic render tag');
        }
        let output = attributes;
        let slots = '';
        let data = wrapped;
        if (isCall(data, '_g') && data.arguments.length === 2) {
            output += attr('v-on', expression(data.arguments[1]));
            data = data.arguments[0];
        }
        if (isCall(data, '_b') && [4, 5].includes(data.arguments.length)) {
            const [inner, name, bindings, property, sync] = data.arguments;
            if (name.value !== tag.value || !boolean(property) || sync && !boolean(sync)) {
                unsupported('Dynamic VNode binding flags');
            }
            const modifiers = (booleanValue(property) ? '.prop' : '') + (booleanValue(sync) ? '.sync' : '');
            output += attr('v-bind' + modifiers, expression(bindings));
            data = inner;
        }
        const dataProperties = properties(data);
        const directives = (dataProperties.get('directives')?.elements ?? []).map(properties);
        const nativeModel = directives.find(item => item.get('name')?.value === 'model');
        const nativeModelName = nativeModel?.get('rawName')?.value ?? '';
        const elementType = dataProperties.get('attrs') && properties(dataProperties.get('attrs')).get('type')?.value;
        const inputEvent = tag.value === 'select' || ['checkbox', 'radio'].includes(elementType) ||
            nativeModelName.includes('.lazy') ? 'change' : 'input';

        for (const [key, value] of dataProperties) {
            if (key === 'attrs' || key === 'domProps') {
                for (const [name, item] of properties(value)) {
                    if (nativeModel && key === 'domProps' && ['value', 'checked'].includes(name)) continue;
                    if (key === 'domProps' && ['innerHTML', 'textContent'].includes(name) &&
                        isCall(item, '_s') && item.arguments.length === 1) {
                        output += attr(name === 'innerHTML' ? 'v-html' : 'v-text', expression(item.arguments[0]));
                    } else if (key === 'attrs' && item.type === 'Literal' && typeof item.value === 'string') {
                        output += attr(name, item.value);
                    } else if (key === 'attrs' && name === 'src' && requireName && item.type === 'CallExpression' &&
                        item.callee.type === 'Identifier' && item.callee.name === requireName && item.arguments.length === 1 &&
                        Object.hasOwn(assets, item.arguments[0].value)) {
                        const id = item.arguments[0].value;
                        imports.set(assets[id], id);
                        output += attr(name, assets[id]);
                    } else {
                        output += attr(`:${name}${key === 'domProps' ? '.prop' : ''}`, expression(item));
                    }
                }
            } else if (key === 'staticClass') {
                output += attr('class', value.value);
            } else if (key === 'staticStyle') {
                const declarations = [...properties(value)].map(([name, item]) => {
                    if (item.type !== 'Literal') unsupported('Dynamic value in staticStyle');
                    return `${name}: ${item.value}`;
                });
                output += attr('style', declarations.join('; '));
            } else if (['key', 'ref', 'slot', 'class', 'style'].includes(key)) {
                if (key === 'slot' && dataProperties.has('attrs') && properties(dataProperties.get('attrs')).has('slot')) continue;
                output += value.type === 'Literal' && typeof value.value === 'string' ?
                    attr(key, value.value) : attr(`:${key}`, expression(value));
            } else if (key === 'refInFor' && boolean(value)) {
                // The enclosing v-for supplies this flag when recompiled.
            } else if (key === 'directives') {
                for (const directive of directives) {
                    const name = directive.get('rawName')?.value;
                    if (!name) unsupported('Directive name is not static');
                    output += directive.has('value')
                        ? attr(name, expressionSource(directive.get('value'), directive.get('expression')?.value))
                        : ` ${name}`;
                }
            } else if (key === 'model') {
                const model = properties(value);
                const modifiers = new Set();
                visit(model.get('callback'), part => {
                    if (part.type === 'CallExpression' && memberName(part.callee) === 'trim') modifiers.add('trim');
                    if (isCall(part, '_n')) modifiers.add('number');
                });
                const suffix = [...modifiers].sort().map(item => `.${item}`).join('');
                output += attr(`v-model${suffix}`, expressionSource(model.get('value'), model.get('expression')?.value));
            } else if (key === 'on' || key === 'nativeOn') {
                for (const [name, handler] of properties(value)) {
                    const {event, modifiers} = eventModifiers(name, key === 'nativeOn');
                    if (nativeModel && key === 'on' && event === inputEvent && handler.type !== 'ArrayExpression') continue;
                    if (nativeModel && key === 'on' && event === 'blur' &&
                        /\.(trim|number)\b/.test(nativeModelName)) continue;
                    if (handler.type === 'ArrayExpression') unsupported('Multiple handlers for one event');
                    const recovered = handlerValue(handler);
                    const suffix = [...recovered.modifiers, ...modifiers].map(item => `.${item}`).join('');
                    output += attr(`@${event}${suffix}`, recovered.value);
                }
            } else if (key === 'scopedSlots') {
                slots = slotTemplate(value, renderNodes);
            } else {
                unsupported(`Unknown VNode data field ${key}`);
            }
        }
        const children = renderNodes(childNodes) + slots;
        if (voidElements.has(tag.value)) {
            if (children) unsupported('Void element with children');
            return `<${tag.value}${output}>`;
        }
        return `<${tag.value}${output}>${children}</${tag.value}>`;
    }

    function renderNodes(node, attributes = '', grouped = false) {
        if (!node) return '';
        if (node.type === 'ArrayExpression') {
            let children = node.elements.map(item => renderNodes(item, '', true)).join('');
            // Vue otherwise collapses a single direct v-for child to the list itself.
            if (node.elements.length === 1 && isCall(node.elements[0], '_l') &&
                !/^<(template|slot)(\s|>)/.test(children)) {
                children = `<template>${children}</template>`;
            }
            return attributes || grouped ? `<template${attributes}>${children}</template>` : children;
        }
        if (node.type === 'ConditionalExpression') {
            let result = '';
            let directive = 'v-if';
            while (node.type === 'ConditionalExpression') {
                const inverted = isEmpty(node.consequent);
                const test = inverted ? unary(node.test) : node.test;
                const branch = inverted ? node.alternate : node.consequent;
                if (inverted && branch.type === 'ConditionalExpression') unsupported('Nested inverted conditional');
                result += renderNodes(branch, attributes + attr(directive, expression(test)));
                if (inverted || isEmpty(node.alternate)) return result;
                node = node.alternate;
                directive = 'v-else-if';
            }
            return result + renderNodes(node, attributes + ' v-else');
        }
        if (node.type !== 'CallExpression') unsupported(`Cannot invert ${node.type} as a VNode`);
        if (node.callee === h) return element(node, attributes);
        if (isCall(node, '_v') && node.arguments.length === 1 && !attributes) return textTemplate(node.arguments[0]);
        if (isCall(node, '_m')) {
            const index = node.arguments[0]?.value;
            if (!staticPrograms[index] || staticOnStack.has(index)) unsupported('Static render index is unavailable');
            staticOnStack.add(index);
            const result = renderNodes(staticPrograms[index], attributes);
            staticOnStack.delete(index);
            return result;
        }
        if (isEmpty(node) && !attributes) return '<!---->';
        if (isCall(node, '_l')) {
            const [source, iterator] = node.arguments;
            const callback = iterator.body.body;
            if (iterator.params.some(parameter => parameter.type !== 'Identifier') || callback.length !== 1 ||
                callback[0].type !== 'ReturnStatement') unsupported('List has a dynamic callback body');
            const parameters = iterator.params.map(({name}) => name);
            const aliases = recoverBindingNames(callback[0].argument, parameters);
            const actual = parameters.map(name => aliases.get(name)?.name ?? name);
            const names = actual.length > 1 ? `(${actual.join(', ')})` : actual[0];
            const content = renderNodes(rewrite(callback[0].argument, aliases), attr('v-for', `${names} in ${expression(source)}`));
            return attributes ? `<template${attributes}>${content}</template>` : content;
        }
        if (isCall(node, '_t') && node.arguments.length <= 3) {
            const [name, fallback, data] = node.arguments;
            if (name?.type !== 'Literal') unsupported('Dynamic slot outlet');
            const named = name.value === 'default' ? '' : attr('name', name.value);
            const slotProps = data?.type === 'ObjectExpression' ?
                [...properties(data)].map(([key, value]) => attr(`:${key}`, expression(value))).join('') : '';
            return `<slot${attributes}${named}${slotProps}>${fallback?.value === null ? '' : renderNodes(fallback)}</slot>`;
        }
        return unsupported(`Unknown render helper ${memberName(node.callee) ?? node.callee.name ?? node.callee.type}`);
    }
    return {template: renderNodes(program), imports};
}

function createArguments(node) {
    const args = node.arguments;
    const hasData = args[1]?.type === 'ObjectExpression' || isCall(args[1], '_b') || isCall(args[1], '_g');
    const data = hasData ? args[1] : {type: 'ObjectExpression', properties: []};
    const children = args[hasData ? 2 : 1];
    const normalizationType = args[hasData ? 3 : 2]?.value ?? 0;
    return [args[0], data, children, normalizationType];
}

function singleStatement(node) {
    return node?.type === 'BlockStatement' && node.body.length === 1 ? node.body[0] : node;
}

function normalizeFunction(fn, bindings, depth) {
    const aliases = new Map(bindings);
    const parameters = fn.params.map((parameter, index) => {
        if (parameter.type !== 'Identifier') unsupported('Unexpected compiled function parameter');
        const stable = identifier(`__parameter${depth}_${index}`);
        aliases.set(parameter.name, stable);
        return stable;
    });
    let locals = 0;
    function declareLocals(statement) {
        if (!statement || typeof statement !== 'object') return;
        if (Array.isArray(statement)) {
            statement.forEach(declareLocals);
        } else if (statement.type === 'VariableDeclaration') {
            for (const declaration of statement.declarations) {
                if (declaration.id.type !== 'Identifier' || statement.kind !== 'var') {
                    unsupported('Unexpected compiled variable declaration');
                }
                aliases.set(declaration.id.name, identifier(`__local${depth}_${locals++}`));
            }
        } else if (statement.type && !statement.type.includes('Function')) {
            Object.values(statement).forEach(declareLocals);
        }
    }
    const references = new Map();
    visit(fn.body, node => {
        if (node.type === 'Identifier') references.set(node.name, (references.get(node.name) ?? 0) + 1);
    });
    let body = fn.body.body.flatMap(statement =>
        statement.type === 'VariableDeclaration' && statement.kind === 'var'
            ? statement.declarations.map(declaration => {
                const {id, init} = declaration;
                if (!references.has('eval') && id.type === 'Identifier' && references.get(id.name) === 1 &&
                    memberName(init) !== null && !init.computed &&
                    fn.params.some(parameter => parameter.name === init.object.name)) {
                    return {type: 'ExpressionStatement', expression: init};
                }
                return {...statement, declarations: [declaration]};
            })
            : [statement]);
    declareLocals(body);
    const first = body[0];
    const firstBranch = singleStatement(first?.consequent);
    if (body.length === 2 && first.type === 'IfStatement' && !first.alternate &&
        firstBranch?.type === 'ReturnStatement' && body[1].type === 'ReturnStatement') {
        body = [{type: 'ReturnStatement', argument: {
            type: 'ConditionalExpression',
            test: first.test, consequent: firstBranch.argument, alternate: body[1].argument
        }}];
    }
    return ['Function', parameters.length, signature(body, aliases, depth + 1)];
}

function signature(node, bindings = new Map(), depth = 0) {
    // Compare the render AST after treating Vue and Terser's known equivalent
    // shorthands alike. Keep child normalization and callback bodies in the check.
    if (node === null || typeof node !== 'object') return node;
    if (Array.isArray(node)) return node.map(item => signature(item, bindings, depth));
    const sig = item => signature(item, bindings, depth);
    if (node === h || node === vue) return ['Identifier', node.name];
    if (isUndefined(node) || node.type === 'Identifier' && node.name === 'undefined' && !bindings.has('undefined')) {
        return ['Undefined'];
    }
    if (node.type === 'Identifier') return ['Identifier', bindings.get(node.name)?.name ?? node.name];
    if (node.type === 'Literal') return ['Literal', node.regex ?? node.value];
    if (node.type === 'UnaryExpression' && node.operator === '!' && node.argument.type === 'Literal') {
        return ['Literal', !node.argument.value];
    }
    if (node.type === 'UnaryExpression' && node.operator === '!' && node.argument.type === 'BinaryExpression') {
        const inverse = {'===': '!==', '!==': '===', '==': '!=', '!=': '=='};
        if (Object.hasOwn(inverse, node.argument.operator)) {
            return sig({...node.argument, operator: inverse[node.argument.operator]});
        }
    }
    if (node.type === 'MemberExpression') {
        const staticProperty = memberName(node);
        return ['Member', sig(node.object), staticProperty ?? sig(node.property), node.optional || false];
    }
    if (node.type === 'CallExpression' && node.callee === h) {
        const [tag, data, children, normalization] = createArguments(node);
        return ['CreateElement', sig(tag), sig(data), sig(children ?? null), normalization];
    }
    if (isCall(node, '_e') && (node.arguments.length === 0 ||
        node.arguments.length === 1 && node.arguments[0].value === '')) return ['EmptyVNode'];
    if (node.type === 'Property' && !node.computed && node.kind === 'init') {
        return ['Property', propertyName(node), sig(node.value)];
    }
    if (node.type === 'ConditionalExpression' && isEmpty(node.consequent) && !isEmpty(node.alternate)) {
        return sig({...node, test: unary(node.test), consequent: node.alternate, alternate: node.consequent});
    }
    if (node.type === 'ConditionalExpression' && boolean(node.consequent) && boolean(node.alternate) &&
        booleanValue(node.consequent) !== booleanValue(node.alternate)) {
        return sig(booleanValue(node.consequent) ? unary(unary(node.test)) : unary(node.test));
    }
    if (node.type === 'IfStatement') {
        const consequent = singleStatement(node.consequent);
        const alternate = singleStatement(node.alternate);
        if (consequent.type === 'ExpressionStatement' && alternate?.type === 'ExpressionStatement') {
            return sig({type: 'ExpressionStatement', expression: {
                type: 'ConditionalExpression', test: node.test,
                consequent: consequent.expression, alternate: alternate.expression
            }});
        }
        return ['IfStatement', sig(node.test), sig(consequent), sig(alternate)];
    }
    if (node.type === 'FunctionExpression' && !node.id && !node.async && !node.generator) {
        return normalizeFunction(node, bindings, depth);
    }
    if (node.type === 'BinaryExpression' && ['===', '!==', '==', '!='].includes(node.operator) &&
        (node.left.type === 'Literal' || boolean(node.left)) &&
        node.right.type !== 'Literal' && !boolean(node.right)) {
        return sig({...node, left: node.right, right: node.left});
    }
    return [node.type, Object.fromEntries(
        Object.keys(node).sort().filter(key => !['type', 'start', 'end', 'raw', 'loc'].includes(key))
            .map(key => [key, sig(node[key])])
    )];
}

function slotHashNode(node) {
    const [, context, forceUpdate, hash] = node.arguments ?? [];
    if (memberName(node.callee) === '_u' && node.arguments.length === 4 && context?.value === null &&
        boolean(forceUpdate) && !booleanValue(forceUpdate) && Number.isInteger(hash?.value)) return hash;
    return null;
}

function scopedSlotHashes(node) {
    const hashes = [];
    visit(node, candidate => {
        if (candidate.type !== 'CallExpression') return;
        const hash = slotHashNode(candidate);
        if (hash) hashes.push(hash);
    });
    return hashes;
}

function compileRestored(template, imports, options) {
    const compiled = vueCompiler.compile(template, {preserveWhitespace: false, comments: true});
    if (compiled.errors.length) return {errors: compiled.errors};
    const parameters = options.functional ? '_h,_vm' : '';
    const renderFunction = code => `function(${parameters}){${code}}`;
    const output = transpileTemplate(`var render = ${renderFunction(compiled.render)};
        var staticRenderFns = [${compiled.staticRenderFns.map(renderFunction).join(',')}];`,
    {transforms: {stripWithFunctional: Boolean(options.functional)}});
    const [renderDecl, staticDecl] = parse(output, {ecmaVersion: 'latest'}).body;
    const render = renderDecl.declarations[0].init;
    const staticFns = staticDecl.declarations[0].init;

    function restoreBuildMetadata(node, source, slotHashes) {
        if (imports.size && !options.requireName) throw new Error('The restored asset imports need a webpack require binding');
        const replacements = [];
        if (imports.size) visit(node, candidate => {
            if (candidate.type === 'Property' && !candidate.computed &&
                propertyName(candidate) === 'src' && candidate.value.type === 'Literal' &&
                imports.has(candidate.value.value)) {
                const asset = imports.get(candidate.value.value);
                replacements.push({
                    start: candidate.value.start - node.start,
                    end: candidate.value.end - node.start,
                    text: `${options.requireName}(${JSON.stringify(asset)})`
                });
            }
        });
        if (slotHashes) {
            const hashes = scopedSlotHashes(node);
            if (hashes.length !== slotHashes.length) unsupported('Scoped slot hash count differs from baseline');
            for (const [index, hash] of hashes.entries()) {
                replacements.push({
                    start: hash.start - node.start,
                    end: hash.end - node.start,
                    text: String(slotHashes[index])
                });
            }
        }
        for (const {start, end, text} of replacements.sort((a, b) => b.start - a.start)) {
            source = source.slice(0, start) + text + source.slice(end);
        }
        return source;
    }
    return {
        render: restoreBuildMetadata(render, output.slice(render.start, render.end), options.slotHashes?.render),
        staticRenderFns: restoreBuildMetadata(staticFns, output.slice(staticFns.start, staticFns.end), options.slotHashes?.staticRenderFns)
    };
}

function compileTemplate(template, {assets = {}, ...options} = {}) {
    const candidate = compileRestored(template, new Map(Object.entries(assets)), options);
    if (candidate.errors?.length) throw new Error(candidate.errors.join('; '));
    return candidate;
}

function canonicalRender(render, staticRenderFns, functional) {
    const staticFns = parseExpression(staticRenderFns);
    if (staticFns.type !== 'ArrayExpression') unsupported('Static render functions must be an array');
    return [renderBody(parseExpression(render), functional), staticFns.elements.map(fn => renderBody(fn, functional))];
}

function firstDifference(original, candidate, path) {
    if (Object.is(original, candidate)) return null;
    if (!original || !candidate || typeof original !== 'object' || typeof candidate !== 'object' ||
        Array.isArray(original) !== Array.isArray(candidate)) return path;
    const keys = Object.keys(original);
    if (keys.length !== Object.keys(candidate).length) return path;
    for (const key of keys) {
        const child = path + (Array.isArray(original) ? `[${key}]` : `.${key}`);
        if (!Object.hasOwn(candidate, key)) return child;
        const difference = firstDifference(original[key], candidate[key], child);
        if (difference) return difference;
    }
    return null;
}

function renderDifference(original, candidate, functional) {
    const signatures = ([root, staticRoots]) => ({
        render: signature(root), staticRenderFns: staticRoots.map(node => signature(node))
    });
    const originalSignatures = signatures(original);
    const candidateSignatures = signatures(canonicalRender(candidate.render, candidate.staticRenderFns, functional));
    return firstDifference(originalSignatures, candidateSignatures, 'component');
}

function restoreTemplate({render, staticRenderFns = '[]', ...options}) {
    try {
        const original = canonicalRender(render, staticRenderFns, options.functional);
        const recovered = renderTemplate(...original, options);
        // Vue hashes the code it generated for conditional slots, so formatting and minification
        // obscure the original key even when the slot structure can be restored.
        const slotHashes = {
            render: scopedSlotHashes(original[0]).map(node => node.value),
            staticRenderFns: original[1].flatMap(node => scopedSlotHashes(node).map(hash => hash.value))
        };
        const hasHashes = slotHashes.render.length || slotHashes.staticRenderFns.length;
        let reason;
        for (const template of new Set([formatTemplate(recovered.template), recovered.template])) {
            try {
                const candidate = compileRestored(template, recovered.imports, {
                    ...options, slotHashes: hasHashes ? slotHashes : undefined
                });
                if (candidate.errors?.length) {
                    reason = 'Vue compiler rejected template: ' + candidate.errors[0];
                    continue;
                }
                const difference = renderDifference(original, candidate, options.functional);
                if (!difference) {
                    return {...candidate, template, reason: null, assets: Object.fromEntries(recovered.imports),
                        ...(hasHashes ? {slotHashes} : {})};
                }
                reason = 'Recompiled render differs from baseline at ' + difference;
            } catch (error) {
                if (!(error instanceof UnsupportedRender)) throw error;
                reason = error.message;
            }
        }
        unsupported(reason);
    } catch (error) {
        if (!(error instanceof UnsupportedRender)) throw error;
        return {render, staticRenderFns, template: null, reason: error.message};
    }
}

function findRenderPairs(factorySource, exported) {
    const fn = parseExpression(factorySource);
    const declarations = new Map();
    for (const statement of fn.body.body) {
        if (statement.type !== 'VariableDeclaration') continue;
        for (const {id, init} of statement.declarations) {
            if (id.type === 'Identifier' && init) declarations.set(id.name, init);
        }
    }
    const lastExpression = node => node.type === 'SequenceExpression' ? node.expressions.at(-1) : node;
    const resolve = node => lastExpression(node.type === 'Identifier' ? declarations.get(node.name) ?? node : node);
    const range = node => [node.start - 1, node.end - 1]; // parseExpression wraps the factory in parentheses.
    const requireName = fn.params[2]?.name;
    if (exported) {
        const getters = new Map();
        visit(fn.body, node => {
            if (node.type !== 'CallExpression' || memberName(node.callee) !== 'd' ||
                node.callee.object.name !== requireName || node.arguments.length !== 3) return;
            const [target, name, getter] = node.arguments;
            const [statement] = getter.body?.body ?? [];
            if (target.name === fn.params[1]?.name && name.type === 'Literal' && statement?.type === 'ReturnStatement') {
                getters.set(name.value, resolve(statement.argument));
            }
        });
        const render = getters.get(exported.renderExport);
        const statics = getters.get(exported.staticExport);
        return render?.type === 'FunctionExpression' && statics?.type === 'ArrayExpression'
            ? [{renderRange: range(render), staticRange: range(statics), scopeId: exported.scopeId, requireName,
                ...(exported.functional ? {functional: true} : {})}]
            : [];
    }
    const pairs = [];
    visit(fn.body, node => {
        if (node.type !== 'CallExpression' || node.arguments.length !== 7) return;
        const [, render, staticRenderFns, functional, , scopeId] = node.arguments;
        if (!boolean(functional) || scopeId.type !== 'Literal' ||
            !(scopeId.value === null || /^[a-f0-9]{8}$/.test(scopeId.value))) return;
        const renderNode = resolve(render);
        const staticNode = resolve(staticRenderFns);
        if (renderNode.type !== 'FunctionExpression' || staticNode.type !== 'ArrayExpression') return;
        pairs.push({
            renderRange: range(renderNode),
            staticRange: range(staticNode),
            scopeId: scopeId.value,
            requireName,
            ...(booleanValue(functional) ? {functional: true} : {})
        });
    });
    return pairs.sort((a, b) => a.renderRange[0] - b.renderRange[0]);
}

module.exports = {compileTemplate, findRenderPairs, restoreTemplate};
