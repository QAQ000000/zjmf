  // Baseline module f421 in js/commodityManagement~31ecd969.d223acdd.js:1:21782
  "0:f421": function (t, e, r) {
  "use strict";

  r.d(e, "x", function () {
    return a;
  }), r.d(e, "w", function () {
    return o;
  }), r.d(e, "p", function () {
    return u;
  }), r.d(e, "l", function () {
    return i;
  }), r.d(e, "m", function () {
    return s;
  }), r.d(e, "s", function () {
    return c;
  }), r.d(e, "c", function () {
    return l;
  }), r.d(e, "t", function () {
    return d;
  }), r.d(e, "q", function () {
    return p;
  }), r.d(e, "h", function () {
    return m;
  }), r.d(e, "a", function () {
    return f;
  }), r.d(e, "k", function () {
    return g;
  }), r.d(e, "u", function () {
    return _;
  }), r.d(e, "F", function () {
    return b;
  }), r.d(e, "E", function () {
    return h;
  }), r.d(e, "z", function () {
    return v;
  }), r.d(e, "C", function () {
    return y;
  }), r.d(e, "y", function () {
    return x;
  }), r.d(e, "v", function () {
    return j;
  }), r.d(e, "A", function () {
    return O;
  }), r.d(e, "D", function () {
    return k;
  }), r.d(e, "o", function () {
    return w;
  }), r.d(e, "B", function () {
    return G;
  }), r.d(e, "i", function () {
    return F;
  }), r.d(e, "e", function () {
    return $;
  }), r.d(e, "d", function () {
    return S;
  }), r.d(e, "b", function () {
    return L;
  }), r.d(e, "j", function () {
    return z;
  }), r.d(e, "n", function () {
    return C;
  }), r.d(e, "r", function () {
    return D;
  }), r.d(e, "f", function () {
    return R;
  }), r.d(e, "g", function () {
    return V;
  });
  var n = r("a27e");
  function a(t) {
    return Object(n["a"])({
      url: "product_list_page",
      params: t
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
  function u(t) {
    return Object(n["a"])({
      url: "save_product_group",
      method: "post",
      data: t
    });
  }
  function i(t) {
    return Object(n["a"])({
      url: "del_product_group",
      method: "delete",
      data: {
        id: t
      }
    });
  }
  function s(t) {
    return Object(n["a"])({
      url: "del_product",
      method: "delete",
      data: {
        id: t
      }
    });
  }
  function c(t) {
    return Object(n["a"])({
      url: "add_product_page",
      params: t
    });
  }
  function l(t) {
    return Object(n["a"])({
      url: "create_product",
      method: "post",
      data: t
    });
  }
  function d(t) {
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
  function f(t) {
    return Object(n["a"])({
      url: "product_downloadcats",
      method: "post",
      data: t
    });
  }
  function g(t) {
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
  function v(t) {
    return Object(n["a"])({
      url: "get_upstream_products",
      params: t
    });
  }
  function y(t) {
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
  function j(t) {
    return Object(n["a"])({
      url: "product_selectcates",
      params: {
        productid: t
      }
    });
  }
  function O(t) {
    return Object(n["a"])({
      url: "product_manage_downloads",
      method: "post",
      data: t
    });
  }
  function k(t) {
    return Object(n["a"])({
      url: "update_firstgroupsort",
      method: "post",
      data: t
    });
  }
  function w(t) {
    return Object(n["a"])({
      url: "edit_product_first_group_page",
      params: t
    });
  }
  function G(t) {
    return Object(n["a"])({
      url: "save_product_first_group",
      method: "post",
      data: t
    });
  }
  function F(t) {
    return Object(n["a"])({
      url: "del_product_first_group",
      method: "delete",
      data: t
    });
  }
  function $(t) {
    return Object(n["a"])({
      url: "advanced_options/page",
      params: t
    });
  }
  function S(t) {
    return Object(n["a"])({
      url: "advanced_options/create",
      method: "post",
      data: t
    });
  }
  function L(t) {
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
  function C(t) {
    return Object(n["a"])({
      url: "advanced_options/deleteresult",
      method: "delete",
      params: t
    });
  }
  function D(t) {
    return Object(n["a"])({
      url: "edit_stock",
      method: "post",
      data: t
    });
  }
  function R() {
    return Object(n["a"])({
      url: "options/config_options_check_os"
    });
  }
  function V(t) {
    return Object(n["a"])({
      url: "options/config_options_check_os/".concat(t),
      method: "post"
    });
  }
},
  // Baseline module fe3a in js/commodityManagement~31ecd969.d223acdd.js:1:25592
  "0:fe3a": function (t, e, r) {},
