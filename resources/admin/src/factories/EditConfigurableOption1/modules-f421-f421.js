  // Baseline module f421 in js/EditConfigurableOption1~31ecd969.8ea9d53c.js:1:77944
  "0:f421": function (e, t, i) {
  "use strict";

  i.d(t, "x", function () {
    return o;
  }), i.d(t, "w", function () {
    return n;
  }), i.d(t, "p", function () {
    return r;
  }), i.d(t, "l", function () {
    return l;
  }), i.d(t, "m", function () {
    return s;
  }), i.d(t, "s", function () {
    return u;
  }), i.d(t, "c", function () {
    return c;
  }), i.d(t, "t", function () {
    return p;
  }), i.d(t, "q", function () {
    return y;
  }), i.d(t, "h", function () {
    return d;
  }), i.d(t, "a", function () {
    return m;
  }), i.d(t, "k", function () {
    return f;
  }), i.d(t, "u", function () {
    return h;
  }), i.d(t, "F", function () {
    return _;
  }), i.d(t, "E", function () {
    return x;
  }), i.d(t, "z", function () {
    return g;
  }), i.d(t, "C", function () {
    return C;
  }), i.d(t, "y", function () {
    return b;
  }), i.d(t, "v", function () {
    return v;
  }), i.d(t, "A", function () {
    return F;
  }), i.d(t, "D", function () {
    return O;
  }), i.d(t, "o", function () {
    return T;
  }), i.d(t, "B", function () {
    return $;
  }), i.d(t, "i", function () {
    return w;
  }), i.d(t, "e", function () {
    return D;
  }), i.d(t, "d", function () {
    return q;
  }), i.d(t, "b", function () {
    return S;
  }), i.d(t, "j", function () {
    return P;
  }), i.d(t, "n", function () {
    return k;
  }), i.d(t, "r", function () {
    return R;
  }), i.d(t, "f", function () {
    return I;
  }), i.d(t, "g", function () {
    return j;
  });
  var a = i("a27e");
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
  function r(e) {
    return Object(a["a"])({
      url: "save_product_group",
      method: "post",
      data: e
    });
  }
  function l(e) {
    return Object(a["a"])({
      url: "del_product_group",
      method: "delete",
      data: {
        id: e
      }
    });
  }
  function s(e) {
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
  function c(e) {
    return Object(a["a"])({
      url: "create_product",
      method: "post",
      data: e
    });
  }
  function p(e) {
    return Object(a["a"])({
      url: "edit_product_page/".concat(e)
    });
  }
  function y(e) {
    return Object(a["a"])({
      url: "edit_product",
      method: "post",
      data: e
    });
  }
  function d(e) {
    return Object(a["a"])({
      url: "product_duplicate",
      method: "post",
      data: e
    });
  }
  function m(e) {
    return Object(a["a"])({
      url: "product_downloadcats",
      method: "post",
      data: e
    });
  }
  function f(e) {
    return Object(a["a"])({
      url: "product_del_custom",
      method: "post",
      data: e
    });
  }
  function h(e) {
    return Object(a["a"])({
      url: "provision/".concat(e)
    });
  }
  function _(e) {
    return Object(a["a"])({
      url: "update_productsort",
      method: "post",
      data: e
    });
  }
  function x(e) {
    return Object(a["a"])({
      url: "update_groupsort",
      method: "post",
      data: e
    });
  }
  function g(e) {
    return Object(a["a"])({
      url: "get_upstream_products",
      params: e
    });
  }
  function C(e) {
    return Object(a["a"])({
      url: "product/sync_product_info",
      method: "post",
      data: e
    });
  }
  function b(e) {
    return Object(a["a"])({
      url: "product/get_upstream_price",
      params: e
    });
  }
  function v(e) {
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
  function O(e) {
    return Object(a["a"])({
      url: "update_firstgroupsort",
      method: "post",
      data: e
    });
  }
  function T(e) {
    return Object(a["a"])({
      url: "edit_product_first_group_page",
      params: e
    });
  }
  function $(e) {
    return Object(a["a"])({
      url: "save_product_first_group",
      method: "post",
      data: e
    });
  }
  function w(e) {
    return Object(a["a"])({
      url: "del_product_first_group",
      method: "delete",
      data: e
    });
  }
  function D(e) {
    return Object(a["a"])({
      url: "advanced_options/page",
      params: e
    });
  }
  function q(e) {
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
  function P(e) {
    return Object(a["a"])({
      url: "advanced_options/deletecondition",
      method: "delete",
      params: e
    });
  }
  function k(e) {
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
  function I() {
    return Object(a["a"])({
      url: "options/config_options_check_os"
    });
  }
  function j(e) {
    return Object(a["a"])({
      url: "options/config_options_check_os/".concat(e),
      method: "post"
    });
  }
},
