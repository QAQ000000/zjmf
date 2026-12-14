const fs = require('node:fs');
const path = require('node:path');
const {build} = require('esbuild');
const {isApplicationFactory} = require('./targets.cjs');

const chartEntryId = '313e';

function frozenChartFactories(inventory) {
    const pending = [...inventory.modules[chartEntryId][0].require];
    const chartOnly = new Set();
    while (pending.length) {
        const id = pending.pop();
        const definitions = inventory.modules[id];
        if (id === chartEntryId || chartOnly.has(id) || definitions.length !== 1 || definitions.some(isApplicationFactory)) continue;
        chartOnly.add(id);
        pending.push(...definitions[0].require);
    }

    // Keep shared dependencies and everything they need. Only the replaced
    // entry stops referencing its frozen dependencies.
    for (const [id, definitions] of Object.entries(inventory.modules)) {
        if (id !== chartEntryId && !chartOnly.has(id)) {
            pending.push(...definitions.flatMap(({require, asyncModule}) => [...require, ...asyncModule]));
        }
    }
    while (pending.length) {
        const id = pending.pop();
        if (!chartOnly.delete(id)) continue;
        const [{require, asyncModule}] = inventory.modules[id];
        pending.push(...require, ...asyncModule);
    }
    return [...chartOnly].map(id => inventory.modules[id][0]);
}

async function compileChartFactory() {
    // The distributed ECharts bundle embeds ZRender. Bundle the CommonJS sources
    // so the chart entry uses the renderer selected by the npm lock.
    const {metafile, outputFiles} = await build({
        absWorkingDir: path.resolve(__dirname, '..'),
        entryPoints: [require.resolve('echarts')],
        bundle: true, platform: 'browser', format: 'cjs', minify: true, write: false,
        define: {'window.__DEV__': 'false'},
        legalComments: 'inline', metafile: true,
    });
    const inputs = Object.keys(metafile.inputs);
    if (!inputs.includes('node_modules/zrender/lib/zrender.js') ||
        inputs.some(file => file.includes('/node_modules/zrender/'))) {
        throw new Error('Expected ECharts to use the locked root ZRender dependency');
    }
    const notices = [
        'echarts/LICENSE', 'echarts/NOTICE', 'echarts/licenses/LICENSE-d3', 'zrender/LICENSE',
    ].map(file => fs.readFileSync(require.resolve(file), 'utf8').replaceAll('*/', '* /'));
    return `function(module,exports){\n/*!\n${notices.join('\n\n')}\n*/\n${outputFiles[0].text}\n}`;
}

module.exports = {chartEntryId, compileChartFactory, frozenChartFactories};
