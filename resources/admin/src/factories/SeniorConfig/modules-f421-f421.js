  // Baseline module f421 in js/SeniorConfig~31ecd969.48fb543e.js:1:30846
  "0:f421": function (t, e, n) {
  "use strict";

  n.d(e, "x", function () {
    return a;
  }), n.d(e, "w", function () {
    return s;
  }), n.d(e, "p", function () {
    return r;
  }), n.d(e, "l", function () {
    return o;
  }), n.d(e, "m", function () {
    return u;
  }), n.d(e, "s", function () {
    return l;
  }), n.d(e, "c", function () {
    return c;
  }), n.d(e, "t", function () {
    return d;
  }), n.d(e, "q", function () {
    return m;
  }), n.d(e, "h", function () {
    return p;
  }), n.d(e, "a", function () {
    return f;
  }), n.d(e, "k", function () {
    return _;
  }), n.d(e, "u", function () {
    return b;
  }), n.d(e, "F", function () {
    return g;
  }), n.d(e, "E", function () {
    return h;
  }), n.d(e, "z", function () {
    return v;
  }), n.d(e, "C", function () {
    return y;
  }), n.d(e, "y", function () {
    return x;
  }), n.d(e, "v", function () {
    return k;
  }), n.d(e, "A", function () {
    return w;
  }), n.d(e, "D", function () {
    return $;
  }), n.d(e, "o", function () {
    return D;
  }), n.d(e, "B", function () {
    return q;
  }), n.d(e, "i", function () {
    return I;
  }), n.d(e, "e", function () {
    return O;
  }), n.d(e, "d", function () {
    return S;
  }), n.d(e, "b", function () {
    return j;
  }), n.d(e, "j", function () {
    return C;
  }), n.d(e, "n", function () {
    return z;
  }), n.d(e, "r", function () {
    return R;
  }), n.d(e, "f", function () {
    return E;
  }), n.d(e, "g", function () {
    return L;
  });
  var i = n("a27e");
  function a(t) {
    return Object(i["a"])({
      url: "product_list_page",
      params: t
    });
  }
  function s(t) {
    return Object(i["a"])({
      url: "edit_product_group_page",
      params: {
        id: t
      }
    });
  }
  function r(t) {
    return Object(i["a"])({
      url: "save_product_group",
      method: "post",
      data: t
    });
  }
  function o(t) {
    return Object(i["a"])({
      url: "del_product_group",
      method: "delete",
      data: {
        id: t
      }
    });
  }
  function u(t) {
    return Object(i["a"])({
      url: "del_product",
      method: "delete",
      data: {
        id: t
      }
    });
  }
  function l(t) {
    return Object(i["a"])({
      url: "add_product_page",
      params: t
    });
  }
  function c(t) {
    return Object(i["a"])({
      url: "create_product",
      method: "post",
      data: t
    });
  }
  function d(t) {
    return Object(i["a"])({
      url: "edit_product_page/".concat(t)
    });
  }
  function m(t) {
    return Object(i["a"])({
      url: "edit_product",
      method: "post",
      data: t
    });
  }
  function p(t) {
    return Object(i["a"])({
      url: "product_duplicate",
      method: "post",
      data: t
    });
  }
  function f(t) {
    return Object(i["a"])({
      url: "product_downloadcats",
      method: "post",
      data: t
    });
  }
  function _(t) {
    return Object(i["a"])({
      url: "product_del_custom",
      method: "post",
      data: t
    });
  }
  function b(t) {
    return Object(i["a"])({
      url: "provision/".concat(t)
    });
  }
  function g(t) {
    return Object(i["a"])({
      url: "update_productsort",
      method: "post",
      data: t
    });
  }
  function h(t) {
    return Object(i["a"])({
      url: "update_groupsort",
      method: "post",
      data: t
    });
  }
  function v(t) {
    return Object(i["a"])({
      url: "get_upstream_products",
      params: t
    });
  }
  function y(t) {
    return Object(i["a"])({
      url: "product/sync_product_info",
      method: "post",
      data: t
    });
  }
  function x(t) {
    return Object(i["a"])({
      url: "product/get_upstream_price",
      params: t
    });
  }
  function k(t) {
    return Object(i["a"])({
      url: "product_selectcates",
      params: {
        productid: t
      }
    });
  }
  function w(t) {
    return Object(i["a"])({
      url: "product_manage_downloads",
      method: "post",
      data: t
    });
  }
  function $(t) {
    return Object(i["a"])({
      url: "update_firstgroupsort",
      method: "post",
      data: t
    });
  }
  function D(t) {
    return Object(i["a"])({
      url: "edit_product_first_group_page",
      params: t
    });
  }
  function q(t) {
    return Object(i["a"])({
      url: "save_product_first_group",
      method: "post",
      data: t
    });
  }
  function I(t) {
    return Object(i["a"])({
      url: "del_product_first_group",
      method: "delete",
      data: t
    });
  }
  function O(t) {
    return Object(i["a"])({
      url: "advanced_options/page",
      params: t
    });
  }
  function S(t) {
    return Object(i["a"])({
      url: "advanced_options/create",
      method: "post",
      data: t
    });
  }
  function j(t) {
    return Object(i["a"])({
      url: "advanced_options/addcondition",
      method: "post",
      data: t
    });
  }
  function C(t) {
    return Object(i["a"])({
      url: "advanced_options/deletecondition",
      method: "delete",
      params: t
    });
  }
  function z(t) {
    return Object(i["a"])({
      url: "advanced_options/deleteresult",
      method: "delete",
      params: t
    });
  }
  function R(t) {
    return Object(i["a"])({
      url: "edit_stock",
      method: "post",
      data: t
    });
  }
  function E() {
    return Object(i["a"])({
      url: "options/config_options_check_os"
    });
  }
  function L(t) {
    return Object(i["a"])({
      url: "options/config_options_check_os/".concat(t),
      method: "post"
    });
  }
},
