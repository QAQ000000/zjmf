// The legacy admin has no Vue sources/build manifest. Preserve its original
// dashboard chunk and rebuild this narrow patch with a content-based filename.
const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');
const root = path.resolve(__dirname, '..');
const js = path.join(root, 'public/admin/js');
let output = fs.readFileSync(path.join(js, 'homePage~31ecd969.7cf539c0.js'), 'utf8');

function replaceOnce(before, after) {
    if (output.split(before).length !== 2) throw new Error('Unexpected legacy dashboard hook: ' + before);
    output = output.replace(before, after);
}

// Permissions can omit any chart, including the entire modules map. Only give
// chart consumers empty data; keep module visibility and all other data intact.
const chartDefaults = ['n.data.modules=n.data.modules||{}', ...[
    'trade', 'sales_ranking', 'staff_sales_ranking',
].map(name => `n.data.modules.${name}=n.data.modules.${name}||[]`)].join(',');
replaceOnce('case 9:"init"===t?', `case 9:${chartDefaults},"init"===t?`);

// ECharts has no instance when its module is hidden and its DOM node is absent.
replaceOnce(
    'resize:function(){this.tradeChart.resize(),this.monthRankChart.resize(),this.monthStaffRankChart.resize()}',
    'resize:function(){this.tradeChart&&this.tradeChart.resize(),this.monthRankChart&&this.monthRankChart.resize(),this.monthStaffRankChart&&this.monthStaffRankChart.resize()}',
);

const hash = crypto.createHash('sha256').update(output).digest('hex').slice(0, 8);
const name = `homePage~31ecd969.${hash}.js`;
fs.writeFileSync(path.join(js, name), output);
const runtimePath = path.join(js, 'app~5a11b65b.94a330a1.js');
const runtime = fs.readFileSync(runtimePath, 'utf8');
const mapping = /("homePage~31ecd969":")[a-f0-9]{8}(?=")/g;
if ([...runtime.matchAll(mapping)].length !== 2) throw new Error('Unexpected dashboard JS/CSS chunk mappings');
// The first hash is JavaScript. Preserve the existing CSS hash.
fs.writeFileSync(runtimePath, runtime.replace(new RegExp(mapping.source), (match, prefix) => prefix + hash));
const indexPath = path.join(root, 'public/admin/index.html');
const index = fs.readFileSync(indexPath, 'utf8');
const runtimeRef = /js\/app~5a11b65b\.94a330a1\.js(?:\?v=[a-f0-9]{8})?/g;
if ([...index.matchAll(runtimeRef)].length !== 1) throw new Error('Unexpected admin runtime reference');
fs.writeFileSync(indexPath, index.replace(runtimeRef, `js/app~5a11b65b.94a330a1.js?v=${hash}`).replace(/\r\n/g, '\n'));
console.log(name);
