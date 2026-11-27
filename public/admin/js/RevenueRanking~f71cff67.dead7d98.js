(window["webpackJsonp"]=window["webpackJsonp"]||[]).push([["RevenueRanking~f71cff67"],{"48fb":function(t,e,n){"use strict";n.d(e,"e",(function(){return r})),n.d(e,"d",(function(){return u})),n.d(e,"b",(function(){return s})),n.d(e,"c",(function(){return o})),n.d(e,"a",(function(){return l}));var a=n("a27e");function r(t){return Object(a["a"])({url:"year_reports",params:t})}function u(){return Object(a["a"])({url:"year_reports_chart"})}function s(t){return Object(a["a"])({url:"new_client",params:t})}function o(t){return Object(a["a"])({url:"product_income",params:t})}function l(t){return Object(a["a"])({url:"forward_client",params:t})}},"4c2b":function(t,e,n){"use strict";n.r(e);var a=function(){var t=this,e=t.$createElement,n=t._self._c||e;return n("div",{},[n("h5",{staticClass:"mt-0"},[t._v(t._s(t.$lang.income_ranked_hint)+" ")]),t.currencies.length?n("div",{staticStyle:{"margin-bottom":"16px"}},[n("span",[t._v(t._s(t.$lang.currency||"币种")+"：")]),n("el-select",{attrs:{value:t.currencyCode,disabled:t.tableLoading,size:"small"},on:{change:t.changeCurrency}},t._l(t.currencies,(function(currency){return n("el-option",{key:currency.code,attrs:{value:currency.code,label:currency.code+" "+currency.prefix+" "+currency.suffix}})})),1)],1):t._e(),n("el-table",{staticStyle:{width:"100%"},attrs:{data:t.tableData,border:""}},[n("div",{attrs:{slot:"empty"},slot:"empty"},[!t.tableData.length&&t.tableLoading?n("span",[n("i",{staticClass:"el-icon-loading"}),t._v(" "+t._s(t.$lang.loading)+" ... ")]):t._e(),t.tableData.length||t.tableLoading?t._e():n("span",[t._v(t._s(t.tableError||t.$lang.no_data))])]),n("el-table-column",{attrs:{prop:"id",label:"ID"}}),n("el-table-column",{attrs:{prop:"username",label:t.$lang.customer_name2},scopedSlots:t._u([{key:"default",fn:function(e){var a=e.row;return[n("div",[n("el-link",{on:{click:function(e){return t.goAbstract(a)}}},[t._v(t._s(a.username))])],1)]}}])}),n("el-table-column",{attrs:{prop:"income_sum",label:t.$lang.income},scopedSlots:t._u([{key:"default",fn:function(e){var a=e.row;return[n("div",[t._v(" "+t._s(a.prefix)+t._s(a.income_sum)+t._s(a.suffix)+" ")])]}}])}),n("el-table-column",{attrs:{prop:"expense_sum",label:t.$lang.expenditure},scopedSlots:t._u([{key:"default",fn:function(e){var a=e.row;return[n("div",[t._v(" "+t._s(a.prefix)+t._s(a.expense_sum)+t._s(a.suffix)+" ")])]}}])}),n("el-table-column",{attrs:{prop:"last",label:t.$lang.surplus},scopedSlots:t._u([{key:"default",fn:function(e){var a=e.row;return[n("div",[t._v(" "+t._s(a.prefix)+t._s(a.last)+t._s(a.suffix)+" ")])]}}])})],1)],1)},r=[],u=(n("96cf"),n("1da1")),s=n("48fb"),o={metaInfo:{title:window.zjmf_cw_lang.revenue_ranking},data:function(){return{tableLoading:!1,tableError:"",tableData:[],currencies:[],currencyCode:""}},created:function(){this.getForwardt()},mounted:function(){},methods:{goAbstract:function(t){this.$router.push({name:"abstract",query:{id:t.id}})},changeCurrency:function(code){this.currencyCode=code;return this.getForwardt()},getForwardt:function () {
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
    }},computed:{},watch:{}},l=o,i=n("2877"),c=Object(i["a"])(l,a,r,!1,null,"ab649ee2",null);e["default"]=c.exports}}]);