  // Baseline module f421 in js/ProductServer~31ecd969.6ab821f9.js:1:46270
  "0:f421": function (e, t, r) {
  "use strict";

  r.d(t, "x", function () {
    return n;
  }), r.d(t, "w", function () {
    return o;
  }), r.d(t, "p", function () {
    return i;
  }), r.d(t, "l", function () {
    return s;
  }), r.d(t, "m", function () {
    return c;
  }), r.d(t, "s", function () {
    return u;
  }), r.d(t, "c", function () {
    return l;
  }), r.d(t, "t", function () {
    return d;
  }), r.d(t, "q", function () {
    return p;
  }), r.d(t, "h", function () {
    return m;
  }), r.d(t, "a", function () {
    return f;
  }), r.d(t, "k", function () {
    return g;
  }), r.d(t, "u", function () {
    return _;
  }), r.d(t, "F", function () {
    return b;
  }), r.d(t, "E", function () {
    return h;
  }), r.d(t, "z", function () {
    return y;
  }), r.d(t, "C", function () {
    return v;
  }), r.d(t, "y", function () {
    return x;
  }), r.d(t, "v", function () {
    return w;
  }), r.d(t, "A", function () {
    return $;
  }), r.d(t, "D", function () {
    return k;
  }), r.d(t, "o", function () {
    return O;
  }), r.d(t, "B", function () {
    return F;
  }), r.d(t, "i", function () {
    return G;
  }), r.d(t, "e", function () {
    return j;
  }), r.d(t, "d", function () {
    return D;
  }), r.d(t, "b", function () {
    return S;
  }), r.d(t, "j", function () {
    return R;
  }), r.d(t, "n", function () {
    return C;
  }), r.d(t, "r", function () {
    return P;
  }), r.d(t, "f", function () {
    return A;
  }), r.d(t, "g", function () {
    return z;
  });
  var a = r("a27e");
  function n(e, { signal } = {}) {
    return Object(a["a"])({
      url: "product_list_page",
      params: e,
      signal
    });
  }
  function o(e) {
    return Object(a["a"])({
      url: "edit_product_group_page",
      params: {
        id: e
      }
    });
  }
  function i(e) {
    return Object(a["a"])({
      url: "save_product_group",
      method: "post",
      data: e
    });
  }
  function s(e) {
    return Object(a["a"])({
      url: "del_product_group",
      method: "delete",
      data: {
        id: e
      }
    });
  }
  function c(e) {
    return Object(a["a"])({
      url: "del_product",
      method: "delete",
      data: {
        id: e
      }
    });
  }
  function u(e) {
    return Object(a["a"])({
      url: "add_product_page",
      params: e
    });
  }
  function l(e) {
    return Object(a["a"])({
      url: "create_product",
      method: "post",
      data: e
    });
  }
  function d(e) {
    return Object(a["a"])({
      url: "edit_product_page/".concat(e)
    });
  }
  function p(e) {
    return Object(a["a"])({
      url: "edit_product",
      method: "post",
      data: e
    });
  }
  function m(e) {
    return Object(a["a"])({
      url: "product_duplicate",
      method: "post",
      data: e
    });
  }
  function f(e) {
    return Object(a["a"])({
      url: "product_downloadcats",
      method: "post",
      data: e
    });
  }
  function g(e) {
    return Object(a["a"])({
      url: "product_del_custom",
      method: "post",
      data: e
    });
  }
  function _(e) {
    return Object(a["a"])({
      url: "provision/".concat(e)
    });
  }
  function b(e) {
    return Object(a["a"])({
      url: "update_productsort",
      method: "post",
      data: e
    });
  }
  function h(e) {
    return Object(a["a"])({
      url: "update_groupsort",
      method: "post",
      data: e
    });
  }
  function y(e) {
    return Object(a["a"])({
      url: "get_upstream_products",
      params: e
    });
  }
  function v(e) {
    return Object(a["a"])({
      url: "product/sync_product_info",
      method: "post",
      data: e
    });
  }
  function x(e) {
    return Object(a["a"])({
      url: "product/get_upstream_price",
      params: e
    });
  }
  function w(e) {
    return Object(a["a"])({
      url: "product_selectcates",
      params: {
        productid: e
      }
    });
  }
  function $(e) {
    return Object(a["a"])({
      url: "product_manage_downloads",
      method: "post",
      data: e
    });
  }
  function k(e) {
    return Object(a["a"])({
      url: "update_firstgroupsort",
      method: "post",
      data: e
    });
  }
  function O(e) {
    return Object(a["a"])({
      url: "edit_product_first_group_page",
      params: e
    });
  }
  function F(e) {
    return Object(a["a"])({
      url: "save_product_first_group",
      method: "post",
      data: e
    });
  }
  function G(e) {
    return Object(a["a"])({
      url: "del_product_first_group",
      method: "delete",
      data: e
    });
  }
  function j(e) {
    return Object(a["a"])({
      url: "advanced_options/page",
      params: e
    });
  }
  function D(e) {
    return Object(a["a"])({
      url: "advanced_options/create",
      method: "post",
      data: e
    });
  }
  function S(e) {
    return Object(a["a"])({
      url: "advanced_options/addcondition",
      method: "post",
      data: e
    });
  }
  function R(e) {
    return Object(a["a"])({
      url: "advanced_options/deletecondition",
      method: "delete",
      params: e
    });
  }
  function C(e) {
    return Object(a["a"])({
      url: "advanced_options/deleteresult",
      method: "delete",
      params: e
    });
  }
  function P(e) {
    return Object(a["a"])({
      url: "edit_stock",
      method: "post",
      data: e
    });
  }
  function A() {
    return Object(a["a"])({
      url: "options/config_options_check_os"
    });
  }
  function z(e) {
    return Object(a["a"])({
      url: "options/config_options_check_os/".concat(e),
      method: "post"
    });
  }
},
  // Baseline module fb6a in js/ProductServer~31ecd969.6ab821f9.js:1:50080
  "0:fb6a": function (e, t, r) {
  "use strict";

  var a = r("23e7"),
    n = r("861d"),
    o = r("e8b5"),
    i = r("23cb"),
    s = r("50c4"),
    c = r("fc6a"),
    u = r("8418"),
    l = r("b622"),
    d = r("1dde"),
    p = r("ae40"),
    m = d("slice"),
    f = p("slice", {
      ACCESSORS: !0,
      0: 0,
      1: 2
    }),
    g = l("species"),
    _ = [].slice,
    b = Math.max;
  a({
    target: "Array",
    proto: !0,
    forced: !m || !f
  }, {
    slice: function (e, t) {
      var r,
        a,
        l,
        d = c(this),
        p = s(d.length),
        m = i(e, p),
        f = i(void 0 === t ? p : t, p);
      if (o(d) && (r = d.constructor, "function" != typeof r || r !== Array && !o(r.prototype) ? n(r) && (r = r[g], null === r && (r = void 0)) : r = void 0, r === Array || void 0 === r)) return _.call(d, m, f);
      for (a = new (void 0 === r ? Array : r)(b(f - m, 0)), l = 0; m < f; m++, l++) m in d && u(a, l, d[m]);
      return a.length = l, a;
    }
  });
},
