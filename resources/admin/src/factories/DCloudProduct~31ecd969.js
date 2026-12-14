export default {
  // Baseline module 0002 in js/DCloudProduct~31ecd969.529282b1.js:1:94
  "0:0002": function (t, e, n) {
  "use strict";

  var r = n("2f23"),
    a = n.n(r);
  a.a;
},
  // Baseline module 129f in js/DCloudProduct~31ecd969.529282b1.js:1:160
  "0:129f": function (t, e) {
  t.exports = Object.is || function (t, e) {
    return t === e ? 0 !== t || 1 / t === 1 / e : t != t && e != e;
  };
},
  // Baseline module 2118 in js/DCloudProduct~31ecd969.529282b1.js:1:538
  "0:2118": function (t, e, n) {
  "use strict";

  n.d(e, "a", function () {
    return r;
  });
  n("d3b7"), n("ac1f"), n("25f0"), n("5319");
  function r() {
    return "xxxxxxxxxxxx4xxxyxxxxxxxxxxxxxxx".replace(/[xy]/g, function (t) {
      var e = 16 * Math.random() | 0,
        n = "x" === t ? e : 3 & e | 8;
      return n.toString(16);
    });
  }
},
  // Baseline module 2f23 in js/DCloudProduct~31ecd969.529282b1.js:1:4759
  "0:2f23": function (t, e, n) {},
  // Baseline module 6533 in js/DCloudProduct~31ecd969.529282b1.js:1:4782
  "0:6533": function (t, e, n) {},
  // Baseline module 6875 in js/DCloudProduct~31ecd969.529282b1.js:1:4805
  "0:6875": function (t, e, n) {
  "use strict";

  var r = n("6533"),
    a = n.n(r);
  a.a;
},
  // Baseline module 6a8e in js/DCloudProduct~31ecd969.529282b1.js:1:4871
  "0:6a8e": function (t, e, n) {
  "use strict";

  n.d(e, "f", function () {
    return a;
  }), n.d(e, "g", function () {
    return o;
  }), n.d(e, "d", function () {
    return c;
  }), n.d(e, "c", function () {
    return i;
  }), n.d(e, "b", function () {
    return u;
  }), n.d(e, "e", function () {
    return s;
  }), n.d(e, "h", function () {
    return l;
  }), n.d(e, "j", function () {
    return d;
  }), n.d(e, "i", function () {
    return p;
  }), n.d(e, "a", function () {
    return m;
  });
  var r = n("a27e");
  function a(t, e) {
    return Object(r["a"])({
      url: "common/get_product_list",
      params: {
        type: t,
        id: e
      }
    });
  }
  function o(t) {
    return Object(r["a"])({
      url: "common/get_promo_code",
      params: {
        type: t
      }
    });
  }
  function c() {
    return Object(r["a"])({
      url: "common/get_getways"
    });
  }
  function i(t) {
    return Object(r["a"])({
      url: "common/get_email_tem",
      params: {
        type: t
      }
    });
  }
  function u() {
    return Object(r["a"])({
      url: "common/get_client_groups"
    });
  }
  function s(t) {
    return Object(r["a"])({
      url: "common/host_list",
      params: {
        uid: t
      }
    });
  }
  function l() {
    return Object(r["a"])({
      url: "common/get_sms_country"
    });
  }
  function d() {
    return Object(r["a"])({
      url: "common/product_config_options"
    });
  }
  function p(t) {
    return Object(r["a"])({
      url: "common/get_upstream_ticket_department_list",
      params: {
        id: t
      }
    });
  }
  function m(t) {
    return Object(r["a"])({
      url: "check_product_as",
      method: "post",
      data: t
    });
  }
},
  // Baseline module 841c in js/DCloudProduct~31ecd969.529282b1.js:1:6057
  "0:841c": function (t, e, n) {
  "use strict";

  var r = n("d784"),
    a = n("825a"),
    o = n("1d80"),
    c = n("129f"),
    i = n("14c3");
  r("search", 1, function (t, e, n) {
    return [function (e) {
      var n = o(this),
        r = void 0 == e ? void 0 : e[t];
      return void 0 !== r ? r.call(e, n) : new RegExp(e)[t](String(n));
    }, function (t) {
      var r = n(e, t, this);
      if (r.done) return r.value;
      var o = a(t),
        u = String(this),
        s = o.lastIndex;
      c(s, 0) || (o.lastIndex = 0);
      var l = i(o, u);
      return c(o.lastIndex, s) || (o.lastIndex = s), null === l ? -1 : l.index;
    }];
  });
},
  // Baseline module f421 in js/DCloudProduct~31ecd969.529282b1.js:1:21308
  "0:f421": function (t, e, n) {
  "use strict";

  n.d(e, "x", function () {
    return a;
  }), n.d(e, "w", function () {
    return o;
  }), n.d(e, "p", function () {
    return c;
  }), n.d(e, "l", function () {
    return i;
  }), n.d(e, "m", function () {
    return u;
  }), n.d(e, "s", function () {
    return s;
  }), n.d(e, "c", function () {
    return l;
  }), n.d(e, "t", function () {
    return d;
  }), n.d(e, "q", function () {
    return p;
  }), n.d(e, "h", function () {
    return m;
  }), n.d(e, "a", function () {
    return g;
  }), n.d(e, "k", function () {
    return f;
  }), n.d(e, "u", function () {
    return _;
  }), n.d(e, "F", function () {
    return b;
  }), n.d(e, "E", function () {
    return h;
  }), n.d(e, "z", function () {
    return v;
  }), n.d(e, "C", function () {
    return y;
  }), n.d(e, "y", function () {
    return x;
  }), n.d(e, "v", function () {
    return w;
  }), n.d(e, "A", function () {
    return $;
  }), n.d(e, "D", function () {
    return O;
  }), n.d(e, "o", function () {
    return j;
  }), n.d(e, "B", function () {
    return k;
  }), n.d(e, "i", function () {
    return D;
  }), n.d(e, "e", function () {
    return P;
  }), n.d(e, "d", function () {
    return R;
  }), n.d(e, "b", function () {
    return C;
  }), n.d(e, "j", function () {
    return z;
  }), n.d(e, "n", function () {
    return F;
  }), n.d(e, "r", function () {
    return I;
  }), n.d(e, "f", function () {
    return S;
  }), n.d(e, "g", function () {
    return q;
  });
  var r = n("a27e");
  function a(t, { signal } = {}) {
    return Object(r["a"])({
      url: "product_list_page",
      params: t,
      signal
    });
  }
  function o(t) {
    return Object(r["a"])({
      url: "edit_product_group_page",
      params: {
        id: t
      }
    });
  }
  function c(t) {
    return Object(r["a"])({
      url: "save_product_group",
      method: "post",
      data: t
    });
  }
  function i(t) {
    return Object(r["a"])({
      url: "del_product_group",
      method: "delete",
      data: {
        id: t
      }
    });
  }
  function u(t) {
    return Object(r["a"])({
      url: "del_product",
      method: "delete",
      data: {
        id: t
      }
    });
  }
  function s(t) {
    return Object(r["a"])({
      url: "add_product_page",
      params: t
    });
  }
  function l(t) {
    return Object(r["a"])({
      url: "create_product",
      method: "post",
      data: t
    });
  }
  function d(t) {
    return Object(r["a"])({
      url: "edit_product_page/".concat(t)
    });
  }
  function p(t) {
    return Object(r["a"])({
      url: "edit_product",
      method: "post",
      data: t
    });
  }
  function m(t) {
    return Object(r["a"])({
      url: "product_duplicate",
      method: "post",
      data: t
    });
  }
  function g(t) {
    return Object(r["a"])({
      url: "product_downloadcats",
      method: "post",
      data: t
    });
  }
  function f(t) {
    return Object(r["a"])({
      url: "product_del_custom",
      method: "post",
      data: t
    });
  }
  function _(t) {
    return Object(r["a"])({
      url: "provision/".concat(t)
    });
  }
  function b(t) {
    return Object(r["a"])({
      url: "update_productsort",
      method: "post",
      data: t
    });
  }
  function h(t) {
    return Object(r["a"])({
      url: "update_groupsort",
      method: "post",
      data: t
    });
  }
  function v(t) {
    return Object(r["a"])({
      url: "get_upstream_products",
      params: t
    });
  }
  function y(t) {
    return Object(r["a"])({
      url: "product/sync_product_info",
      method: "post",
      data: t
    });
  }
  function x(t) {
    return Object(r["a"])({
      url: "product/get_upstream_price",
      params: t
    });
  }
  function w(t) {
    return Object(r["a"])({
      url: "product_selectcates",
      params: {
        productid: t
      }
    });
  }
  function $(t) {
    return Object(r["a"])({
      url: "product_manage_downloads",
      method: "post",
      data: t
    });
  }
  function O(t) {
    return Object(r["a"])({
      url: "update_firstgroupsort",
      method: "post",
      data: t
    });
  }
  function j(t) {
    return Object(r["a"])({
      url: "edit_product_first_group_page",
      params: t
    });
  }
  function k(t) {
    return Object(r["a"])({
      url: "save_product_first_group",
      method: "post",
      data: t
    });
  }
  function D(t) {
    return Object(r["a"])({
      url: "del_product_first_group",
      method: "delete",
      data: t
    });
  }
  function P(t) {
    return Object(r["a"])({
      url: "advanced_options/page",
      params: t
    });
  }
  function R(t) {
    return Object(r["a"])({
      url: "advanced_options/create",
      method: "post",
      data: t
    });
  }
  function C(t) {
    return Object(r["a"])({
      url: "advanced_options/addcondition",
      method: "post",
      data: t
    });
  }
  function z(t) {
    return Object(r["a"])({
      url: "advanced_options/deletecondition",
      method: "delete",
      params: t
    });
  }
  function F(t) {
    return Object(r["a"])({
      url: "advanced_options/deleteresult",
      method: "delete",
      params: t
    });
  }
  function I(t) {
    return Object(r["a"])({
      url: "edit_stock",
      method: "post",
      data: t
    });
  }
  function S() {
    return Object(r["a"])({
      url: "options/config_options_check_os"
    });
  }
  function q(t) {
    return Object(r["a"])({
      url: "options/config_options_check_os/".concat(t),
      method: "post"
    });
  }
},
}
