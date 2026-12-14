export default {
  // Baseline module 11f5 in js/ProductManagement~f71cff67.979a03dd.js:1:98
  "0:11f5": function (t, e, r) {},
  // Baseline module 2118 in js/ProductManagement~f71cff67.979a03dd.js:1:121
  "0:2118": function (t, e, r) {
  "use strict";

  r.d(e, "a", function () {
    return n;
  });
  r("d3b7"), r("ac1f"), r("25f0"), r("5319");
  function n() {
    return "xxxxxxxxxxxx4xxxyxxxxxxxxxxxxxxx".replace(/[xy]/g, function (t) {
      var e = 16 * Math.random() | 0,
        r = "x" === t ? e : 3 & e | 8;
      return r.toString(16);
    });
  }
},
  // Baseline module 6a8e in js/ProductManagement~f71cff67.979a03dd.js:1:384
  "0:6a8e": function (t, e, r) {
  "use strict";

  r.d(e, "f", function () {
    return a;
  }), r.d(e, "g", function () {
    return o;
  }), r.d(e, "d", function () {
    return c;
  }), r.d(e, "c", function () {
    return u;
  }), r.d(e, "b", function () {
    return i;
  }), r.d(e, "e", function () {
    return s;
  }), r.d(e, "h", function () {
    return d;
  }), r.d(e, "j", function () {
    return l;
  }), r.d(e, "i", function () {
    return p;
  }), r.d(e, "a", function () {
    return m;
  });
  var n = r("a27e");
  function a(t, e) {
    return Object(n["a"])({
      url: "common/get_product_list",
      params: {
        type: t,
        id: e
      }
    });
  }
  function o(t) {
    return Object(n["a"])({
      url: "common/get_promo_code",
      params: {
        type: t
      }
    });
  }
  function c() {
    return Object(n["a"])({
      url: "common/get_getways"
    });
  }
  function u(t) {
    return Object(n["a"])({
      url: "common/get_email_tem",
      params: {
        type: t
      }
    });
  }
  function i() {
    return Object(n["a"])({
      url: "common/get_client_groups"
    });
  }
  function s(t) {
    return Object(n["a"])({
      url: "common/host_list",
      params: {
        uid: t
      }
    });
  }
  function d() {
    return Object(n["a"])({
      url: "common/get_sms_country"
    });
  }
  function l() {
    return Object(n["a"])({
      url: "common/product_config_options"
    });
  }
  function p(t) {
    return Object(n["a"])({
      url: "common/get_upstream_ticket_department_list",
      params: {
        id: t
      }
    });
  }
  function m(t) {
    return Object(n["a"])({
      url: "check_product_as",
      method: "post",
      data: t
    });
  }
},
  // Baseline module 752a in js/ProductManagement~f71cff67.979a03dd.js:1:1570
  "0:752a": function (t, e, r) {
  "use strict";

  var n = r("11f5"),
    a = r.n(n);
  a.a;
},
  // Baseline module f421 in js/ProductManagement~f71cff67.979a03dd.js:1:16375
  "0:f421": function (t, e, r) {
  "use strict";

  r.d(e, "x", function () {
    return a;
  }), r.d(e, "w", function () {
    return o;
  }), r.d(e, "p", function () {
    return c;
  }), r.d(e, "l", function () {
    return u;
  }), r.d(e, "m", function () {
    return i;
  }), r.d(e, "s", function () {
    return s;
  }), r.d(e, "c", function () {
    return d;
  }), r.d(e, "t", function () {
    return l;
  }), r.d(e, "q", function () {
    return p;
  }), r.d(e, "h", function () {
    return m;
  }), r.d(e, "a", function () {
    return g;
  }), r.d(e, "k", function () {
    return f;
  }), r.d(e, "u", function () {
    return _;
  }), r.d(e, "F", function () {
    return b;
  }), r.d(e, "E", function () {
    return h;
  }), r.d(e, "z", function () {
    return y;
  }), r.d(e, "C", function () {
    return v;
  }), r.d(e, "y", function () {
    return x;
  }), r.d(e, "v", function () {
    return w;
  }), r.d(e, "A", function () {
    return $;
  }), r.d(e, "D", function () {
    return O;
  }), r.d(e, "o", function () {
    return j;
  }), r.d(e, "B", function () {
    return k;
  }), r.d(e, "i", function () {
    return D;
  }), r.d(e, "e", function () {
    return P;
  }), r.d(e, "d", function () {
    return R;
  }), r.d(e, "b", function () {
    return F;
  }), r.d(e, "j", function () {
    return z;
  }), r.d(e, "n", function () {
    return I;
  }), r.d(e, "r", function () {
    return C;
  }), r.d(e, "f", function () {
    return q;
  }), r.d(e, "g", function () {
    return L;
  });
  var n = r("a27e");
  function a(t, { signal } = {}) {
    return Object(n["a"])({
      url: "product_list_page",
      params: t,
      signal
    });
  }
  function o(t) {
    return Object(n["a"])({
      url: "edit_product_group_page",
      params: {
        id: t
      }
    });
  }
  function c(t) {
    return Object(n["a"])({
      url: "save_product_group",
      method: "post",
      data: t
    });
  }
  function u(t) {
    return Object(n["a"])({
      url: "del_product_group",
      method: "delete",
      data: {
        id: t
      }
    });
  }
  function i(t) {
    return Object(n["a"])({
      url: "del_product",
      method: "delete",
      data: {
        id: t
      }
    });
  }
  function s(t) {
    return Object(n["a"])({
      url: "add_product_page",
      params: t
    });
  }
  function d(t) {
    return Object(n["a"])({
      url: "create_product",
      method: "post",
      data: t
    });
  }
  function l(t) {
    return Object(n["a"])({
      url: "edit_product_page/".concat(t)
    });
  }
  function p(t) {
    return Object(n["a"])({
      url: "edit_product",
      method: "post",
      data: t
    });
  }
  function m(t) {
    return Object(n["a"])({
      url: "product_duplicate",
      method: "post",
      data: t
    });
  }
  function g(t) {
    return Object(n["a"])({
      url: "product_downloadcats",
      method: "post",
      data: t
    });
  }
  function f(t) {
    return Object(n["a"])({
      url: "product_del_custom",
      method: "post",
      data: t
    });
  }
  function _(t) {
    return Object(n["a"])({
      url: "provision/".concat(t)
    });
  }
  function b(t) {
    return Object(n["a"])({
      url: "update_productsort",
      method: "post",
      data: t
    });
  }
  function h(t) {
    return Object(n["a"])({
      url: "update_groupsort",
      method: "post",
      data: t
    });
  }
  function y(t) {
    return Object(n["a"])({
      url: "get_upstream_products",
      params: t
    });
  }
  function v(t) {
    return Object(n["a"])({
      url: "product/sync_product_info",
      method: "post",
      data: t
    });
  }
  function x(t) {
    return Object(n["a"])({
      url: "product/get_upstream_price",
      params: t
    });
  }
  function w(t) {
    return Object(n["a"])({
      url: "product_selectcates",
      params: {
        productid: t
      }
    });
  }
  function $(t) {
    return Object(n["a"])({
      url: "product_manage_downloads",
      method: "post",
      data: t
    });
  }
  function O(t) {
    return Object(n["a"])({
      url: "update_firstgroupsort",
      method: "post",
      data: t
    });
  }
  function j(t) {
    return Object(n["a"])({
      url: "edit_product_first_group_page",
      params: t
    });
  }
  function k(t) {
    return Object(n["a"])({
      url: "save_product_first_group",
      method: "post",
      data: t
    });
  }
  function D(t) {
    return Object(n["a"])({
      url: "del_product_first_group",
      method: "delete",
      data: t
    });
  }
  function P(t) {
    return Object(n["a"])({
      url: "advanced_options/page",
      params: t
    });
  }
  function R(t) {
    return Object(n["a"])({
      url: "advanced_options/create",
      method: "post",
      data: t
    });
  }
  function F(t) {
    return Object(n["a"])({
      url: "advanced_options/addcondition",
      method: "post",
      data: t
    });
  }
  function z(t) {
    return Object(n["a"])({
      url: "advanced_options/deletecondition",
      method: "delete",
      params: t
    });
  }
  function I(t) {
    return Object(n["a"])({
      url: "advanced_options/deleteresult",
      method: "delete",
      params: t
    });
  }
  function C(t) {
    return Object(n["a"])({
      url: "edit_stock",
      method: "post",
      data: t
    });
  }
  function q() {
    return Object(n["a"])({
      url: "options/config_options_check_os"
    });
  }
  function L(t) {
    return Object(n["a"])({
      url: "options/config_options_check_os/".concat(t),
      method: "post"
    });
  }
},
}
