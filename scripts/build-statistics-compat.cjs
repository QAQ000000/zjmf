// Keep the original compiled chunks: the legacy admin Vue sources are absent.
const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');
const root = path.resolve(__dirname, '..');
const js = path.join(root, 'public/admin/js');
const digest = source => crypto.createHash('sha256').update(source).digest('hex').slice(0, 8);

function patchChunk(original, transform) {
    let output = fs.readFileSync(path.join(js, original), 'utf8');
    function replaceOnce(before, after) {
        if (output.split(before).length !== 2) throw new Error('Unexpected statistics hook: ' + before);
        output = output.replace(before, after);
    }
    function replaceMethod(name, nextMarker, implementation) {
        const marker = name + ':function';
        if (output.split(marker).length !== 2) throw new Error('Unexpected statistics method: ' + name);
        const start = output.indexOf(marker), end = output.indexOf(nextMarker, start);
        if (end < 0) throw new Error('Missing statistics method boundary: ' + nextMarker);
        output = output.slice(0, start) + name + ':' + implementation.toString() + output.slice(end);
    }
    transform(replaceOnce, replaceMethod);
    const chunk = original.replace(/\.[a-f0-9]{8}\.js$/, '');
    const hash = digest(output), filename = `${chunk}.${hash}.js`;
    fs.writeFileSync(path.join(js, filename), output);
    return {chunk, hash, filename};
}

const ranking = patchChunk('RevenueRanking~f71cff67.c6c67255.js', (replaceOnce, replaceMethod) => {
    replaceOnce('tableLoading:!1,tableData:[]', 'tableLoading:!1,tableError:"",tableData:[],currencies:[],currencyCode:""');
    replaceOnce(
        't.$lang.income_ranked_hint)+" ")]),n("el-table"',
        't.$lang.income_ranked_hint)+" ")]),t.currencies.length?n("div",{staticStyle:{"margin-bottom":"16px"}},[n("span",[t._v(t._s(t.$lang.currency||"币种")+"：")]),n("el-select",{attrs:{value:t.currencyCode,disabled:t.tableLoading,size:"small"},on:{change:t.changeCurrency}},t._l(t.currencies,(function(currency){return n("el-option",{key:currency.code,attrs:{value:currency.code,label:currency.code+" "+currency.prefix+" "+currency.suffix}})})),1)],1):t._e(),n("el-table"',
    );
    replaceOnce(
        't.tableData.length||t.tableLoading?t._e():n("span",[t._v(t._s(t.$lang.no_data))])',
        't.tableData.length||t.tableLoading?t._e():n("span",[t._v(t._s(t.tableError||t.$lang.no_data))])',
    );
    replaceOnce('getForwardt:function', 'changeCurrency:function(code){this.currencyCode=code;return this.getForwardt()},getForwardt:function');
    replaceMethod('getForwardt', '},computed:', function () {
        var page = this;
        page.tableLoading = true;
        page.tableError = '';
        // A currency change must never display the preceding currency's rows.
        page.tableData = [];
        return Promise.resolve().then(function () {
            return Object(s['a'])(page.currencyCode ? {currency: page.currencyCode} : undefined);
        }).then(function (response) {
            var payload = response && response.data;
            if (!payload || payload.status !== 200 || !Array.isArray(payload.data)
                || !Array.isArray(payload.currencies) || typeof payload.currency_code !== 'string') {
                throw new Error(payload && payload.msg || page.$lang.request_failed || '请求失败，请重试');
            }
            page.tableData = payload.data;
            page.currencies = payload.currencies;
            page.currencyCode = payload.currency_code;
        }).catch(function (error) {
            page.tableError = error && error.message || page.$lang.request_failed || '请求失败，请重试';
            page.tableData = [];
            page.$message.error(page.tableError);
        }).finally(function () {
            page.tableLoading = false;
        });
    });
});

const annual = patchChunk('AnnualStatistics~31ecd969.43761d4b.js', (replaceOnce, replaceMethod) => {
    replaceOnce('tableLoading:!1,total:0,', 'tableLoading:!1,tableError:"",chartError:"",total:0,');
    replaceOnce('resize:function(){this.myChart.resize()}', 'resize:function(){this.myChart&&this.myChart.resize()}');
    replaceOnce(
        't.tableData.length||t.tableLoading?t._e():a("span",[t._v(t._s(t.$lang.no_data))])',
        't.tableData.length||t.tableLoading?t._e():a("span",[t._v(t._s(t.tableError||t.$lang.no_data))])',
    );
    replaceOnce(
        ']):t._e(),t._m(0)',
        ']):t.chartError?a("div",{staticStyle:{padding:"16px",color:"#f56c6c"},attrs:{role:"alert"}},[t._v(t._s(t.chartError))]):t._e(),t._m(0)',
    );
    replaceMethod('getYearDataChart', ',chartFunc:', function () {
        var page = this;
        page.loading = true;
        page.chartError = '';
        return Promise.resolve().then(function () {
            return Object(s['d'])();
        }).then(function (response) {
            var payload = response && response.data, data = payload && payload.data;
            if (!payload || payload.status !== 200 || !data || !data.all || !data.chart
                || !Array.isArray(data.chart.list) || !Array.isArray(data.chart.years)) {
                throw new Error(payload && payload.msg || page.$lang.request_failed || '请求失败，请重试');
            }
            page.all = data.all;
            var series = data.chart.list.map(function (year) {
                return {type: 'bar', barGap: '0%', barWidth: 20,
                    label: {show: true, position: 'top', textStyle: {color: '#666', fontSize: 10}},
                    name: year.year + page.$lang.year, data: year.data, prefix: year.prefix};
            });
            page.chartFunc(1, data.chart.years, page.monthList, series);
        }).catch(function (error) {
            page.chartError = error && error.message || page.$lang.request_failed || '请求失败，请重试';
            page.$message.error(page.chartError);
        }).finally(function () {
            page.loading = false;
        });
    });
    replaceMethod('getYearData', '},computed:', function () {
        var page = this;
        page.tableLoading = true;
        page.tableError = '';
        return Promise.resolve().then(function () {
            return Object(s['e'])(page.query);
        }).then(function (response) {
            var payload = response && response.data, data = payload && payload.data;
            if (!payload || payload.status !== 200 || !data || !Array.isArray(data.year_count)
                || data.year_count_num == null) {
                throw new Error(payload && payload.msg || page.$lang.request_failed || '请求失败，请重试');
            }
            page.total = data.year_count_num;
            page.tableData = data.year_count;
        }).catch(function (error) {
            page.tableError = error && error.message || page.$lang.request_failed || '请求失败，请重试';
            page.tableData = [];
            page.total = 0;
            page.$message.error(page.tableError);
        }).finally(function () {
            page.tableLoading = false;
        });
    });
});

const generated = [ranking, annual];
const runtimePath = path.join(js, 'app~5a11b65b.94a330a1.js');
let runtime = fs.readFileSync(runtimePath, 'utf8');
for (const {chunk, hash} of generated) {
    const mapping = new RegExp('("' + chunk + '":")[a-f0-9]{8}(?=")', 'g');
    if ([...runtime.matchAll(mapping)].length !== 2) throw new Error('Unexpected statistics JS/CSS chunk mappings');
    // The first mapping is JavaScript; leave the existing CSS hash intact.
    runtime = runtime.replace(new RegExp(mapping.source), (match, prefix) => prefix + hash);
}
fs.writeFileSync(runtimePath, runtime);
const indexPath = path.join(root, 'public/admin/index.html');
const index = fs.readFileSync(indexPath, 'utf8');
const runtimeRef = /js\/app~5a11b65b\.94a330a1\.js(?:\?v=[a-f0-9]{8})?/g;
if ([...index.matchAll(runtimeRef)].length !== 1) throw new Error('Unexpected admin runtime reference');
fs.writeFileSync(indexPath, index.replace(runtimeRef, `js/app~5a11b65b.94a330a1.js?v=${digest(runtime)}`).replace(/\r\n/g, '\n'));
generated.forEach(({filename}) => console.log(filename));
