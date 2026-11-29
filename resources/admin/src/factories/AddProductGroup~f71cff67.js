export default {
  // Baseline module 4d80 in js/AddProductGroup~f71cff67.6cedca3a.js:1:96
  "0:4d80": function (e, t, r) {
  "use strict";

  var a = r("6145"),
    o = r.n(a);
  o.a;
},
  // Baseline module 6145 in js/AddProductGroup~f71cff67.6cedca3a.js:1:160
  "0:6145": function (e, t, r) {},
  // Baseline module f421 in js/AddProductGroup~f71cff67.6cedca3a.js:1:8520
  "0:f421": function (e, t, r) {
  "use strict";

  r.d(t, "x", function () {
    return o;
  }), r.d(t, "w", function () {
    return n;
  }), r.d(t, "p", function () {
    return u;
  }), r.d(t, "l", function () {
    return d;
  }), r.d(t, "m", function () {
    return c;
  }), r.d(t, "s", function () {
    return i;
  }), r.d(t, "c", function () {
    return s;
  }), r.d(t, "t", function () {
    return l;
  }), r.d(t, "q", function () {
    return p;
  }), r.d(t, "h", function () {
    return m;
  }), r.d(t, "a", function () {
    return f;
  }), r.d(t, "k", function () {
    return _;
  }), r.d(t, "u", function () {
    return g;
  }), r.d(t, "F", function () {
    return h;
  }), r.d(t, "E", function () {
    return b;
  }), r.d(t, "z", function () {
    return v;
  }), r.d(t, "C", function () {
    return G;
  }), r.d(t, "y", function () {
    return $;
  }), r.d(t, "v", function () {
    return y;
  }), r.d(t, "A", function () {
    return F;
  }), r.d(t, "D", function () {
    return j;
  }), r.d(t, "o", function () {
    return O;
  }), r.d(t, "B", function () {
    return k;
  }), r.d(t, "i", function () {
    return x;
  }), r.d(t, "e", function () {
    return w;
  }), r.d(t, "d", function () {
    return P;
  }), r.d(t, "b", function () {
    return z;
  }), r.d(t, "j", function () {
    return C;
  }), r.d(t, "n", function () {
    return T;
  }), r.d(t, "r", function () {
    return R;
  }), r.d(t, "f", function () {
    return q;
  }), r.d(t, "g", function () {
    return A;
  });
  var a = r("a27e");
  function o(e) {
    return Object(a["a"])({
      url: "product_list_page",
      params: e
    });
  }
  function n(e) {
    return Object(a["a"])({
      url: "edit_product_group_page",
      params: {
        id: e
      }
    });
  }
  function u(e) {
    return Object(a["a"])({
      url: "save_product_group",
      method: "post",
      data: e
    });
  }
  function d(e) {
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
  function i(e) {
    return Object(a["a"])({
      url: "add_product_page",
      params: e
    });
  }
  function s(e) {
    return Object(a["a"])({
      url: "create_product",
      method: "post",
      data: e
    });
  }
  function l(e) {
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
  function _(e) {
    return Object(a["a"])({
      url: "product_del_custom",
      method: "post",
      data: e
    });
  }
  function g(e) {
    return Object(a["a"])({
      url: "provision/".concat(e)
    });
  }
  function h(e) {
    return Object(a["a"])({
      url: "update_productsort",
      method: "post",
      data: e
    });
  }
  function b(e) {
    return Object(a["a"])({
      url: "update_groupsort",
      method: "post",
      data: e
    });
  }
  function v(e) {
    return Object(a["a"])({
      url: "get_upstream_products",
      params: e
    });
  }
  function G(e) {
    return Object(a["a"])({
      url: "product/sync_product_info",
      method: "post",
      data: e
    });
  }
  function $(e) {
    return Object(a["a"])({
      url: "product/get_upstream_price",
      params: e
    });
  }
  function y(e) {
    return Object(a["a"])({
      url: "product_selectcates",
      params: {
        productid: e
      }
    });
  }
  function F(e) {
    return Object(a["a"])({
      url: "product_manage_downloads",
      method: "post",
      data: e
    });
  }
  function j(e) {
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
  function k(e) {
    return Object(a["a"])({
      url: "save_product_first_group",
      method: "post",
      data: e
    });
  }
  function x(e) {
    return Object(a["a"])({
      url: "del_product_first_group",
      method: "delete",
      data: e
    });
  }
  function w(e) {
    return Object(a["a"])({
      url: "advanced_options/page",
      params: e
    });
  }
  function P(e) {
    return Object(a["a"])({
      url: "advanced_options/create",
      method: "post",
      data: e
    });
  }
  function z(e) {
    return Object(a["a"])({
      url: "advanced_options/addcondition",
      method: "post",
      data: e
    });
  }
  function C(e) {
    return Object(a["a"])({
      url: "advanced_options/deletecondition",
      method: "delete",
      params: e
    });
  }
  function T(e) {
    return Object(a["a"])({
      url: "advanced_options/deleteresult",
      method: "delete",
      params: e
    });
  }
  function R(e) {
    return Object(a["a"])({
      url: "edit_stock",
      method: "post",
      data: e
    });
  }
  function q() {
    return Object(a["a"])({
      url: "options/config_options_check_os"
    });
  }
  function A(e) {
    return Object(a["a"])({
      url: "options/config_options_check_os/".concat(e),
      method: "post"
    });
  }
},
}
