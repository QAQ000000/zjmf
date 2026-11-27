// Preserve the original compiled admin chunk; rebuild this narrow compatibility
// change with a content-based filename because the legacy Vue sources are absent.
const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');
const root = path.resolve(__dirname, '..');
const js = path.join(root, 'public/admin/js');
let output = fs.readFileSync(path.join(js, 'WithdrawalAudit~f71cff67.11762cf9.js'), 'utf8');

function replaceOnce(before, after) {
    if (output.split(before).length !== 2) throw new Error('Unexpected withdrawal hook: ' + before);
    output = output.replace(before, after);
}
function replaceMethod(name, next, implementation) {
    const marker = name + ':function';
    if (output.split(marker).length !== 2) throw new Error('Unexpected withdrawal method: ' + name);
    const start = output.indexOf(marker), end = output.indexOf(',' + next + ':', start);
    if (end < 0) throw new Error('Missing withdrawal method boundary: ' + next);
    output = output.slice(0, start) + name + ':' + implementation.toString() + output.slice(end);
}

replaceOnce('tableLoading02:!1,tableLoading:!1,', 'tableLoading02:!1,tableLoading:!1,promotionError:"",profitError:"",');
// These methods still call the original read APIs. An unavailable or failed
// request remains visibly different from a successful result with no records.
replaceMethod('getPromotionList', 'promotionSizeChange', function () {
    var page = this;
    page.tableLoading = true;
    page.promotionError = '';
    return Promise.resolve().then(function () {
        page.$urlUpdate(page.promotionSearch, location.href, page.$route.query);
        return Object(s['a'])(page.promotionSearch);
    }).then(function (response) {
        var payload = response && response.data;
        if (!payload || payload.status !== 200 || !Array.isArray(payload.data) || payload.total == null) {
            throw new Error(payload && payload.msg || page.$lang.request_failed || '请求失败，请重试');
        }
        page.promotionTableData = payload.data;
        page.promotionTotal = payload.total;
    }).catch(function (error) {
        page.promotionError = error && error.message || page.$lang.request_failed || '请求失败，请重试';
        page.promotionTableData = [];
        page.promotionTotal = 0;
        page.$message.error(page.promotionError);
    }).finally(function () {
        page.tableLoading = false;
    });
});
replaceMethod('getProfitList', 'profitSizeChange', function () {
    var page = this;
    page.tableLoading02 = true;
    page.profitError = '';
    return Promise.resolve().then(function () {
        return Object(i['u'])(page.profitSearch);
    }).then(function (response) {
        var payload = response && response.data;
        if (!payload || payload.status !== 200 || !payload.data || !Array.isArray(payload.data.logs) || payload.data.count == null) {
            throw new Error(payload && payload.msg || page.$lang.request_failed || '请求失败，请重试');
        }
        page.profitTableData = payload.data.logs;
        page.profitTotal = payload.data.count;
        page.statusOptions = payload.data.withdraw_status;
        page.typeOptions = payload.data.withdraw_method;
    }).catch(function (error) {
        page.profitError = error && error.message || page.$lang.request_failed || '请求失败，请重试';
        page.profitTableData = [];
        page.profitTotal = 0;
        page.$message.error(page.profitError);
    }).finally(function () {
        page.tableLoading02 = false;
    });
});
replaceMethod('promotionSizeChange', 'promotionSortChange', function (limit) {
    this.promotionSearch.page = 1;
    this.promotionSearch.limit = limit;
    return this.getPromotionList();
});
replaceMethod('profitSizeChange', 'profitSortChange', function (limit) {
    this.profitSearch.page = 1;
    this.profitSearch.limit = limit;
    return this.getProfitList();
});
replaceOnce(
    't.promotionTableData.length||t.tableLoading?t._e():a("span",[t._v(t._s(t.$lang.no_data))])',
    't.promotionTableData.length||t.tableLoading?t._e():a("span",[t._v(t._s(t.promotionError||t.$lang.no_data))])',
);
replaceOnce(
    't.profitTableData.length||t.tableLoading02?t._e():a("span",[t._v(t._s(t.$lang.no_data))])',
    't.profitTableData.length||t.tableLoading02?t._e():a("span",[t._v(t._s(t.profitError||t.$lang.no_data))])',
);

const hash = crypto.createHash('sha256').update(output).digest('hex').slice(0, 8);
const name = `WithdrawalAudit~f71cff67.${hash}.js`;
fs.writeFileSync(path.join(js, name), output);
const runtimePath = path.join(js, 'app~5a11b65b.94a330a1.js');
const runtime = fs.readFileSync(runtimePath, 'utf8');
const mapping = /("WithdrawalAudit~f71cff67":")[a-f0-9]{8}(?=")/g;
if ([...runtime.matchAll(mapping)].length !== 2) throw new Error('Unexpected withdrawal JS/CSS chunk mappings');
// Only replace the first (JavaScript) hash, preserving the CSS mapping.
const updatedRuntime = runtime.replace(new RegExp(mapping.source), (match, prefix) => prefix + hash);
fs.writeFileSync(runtimePath, updatedRuntime);
const runtimeHash = crypto.createHash('sha256').update(updatedRuntime).digest('hex').slice(0, 8);
const indexPath = path.join(root, 'public/admin/index.html');
const index = fs.readFileSync(indexPath, 'utf8');
const runtimeRef = /js\/app~5a11b65b\.94a330a1\.js(?:\?v=[a-f0-9]{8})?/g;
if ([...index.matchAll(runtimeRef)].length !== 1) throw new Error('Unexpected admin runtime reference');
fs.writeFileSync(indexPath, index.replace(runtimeRef, `js/app~5a11b65b.94a330a1.js?v=${runtimeHash}`).replace(/\r\n/g, '\n'));
console.log(name);
