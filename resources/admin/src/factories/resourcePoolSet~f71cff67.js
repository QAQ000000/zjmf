export default {
  // Baseline module 27b5 in js/resourcePoolSet~f71cff67.61b8bdeb.js:1:96
  "0:27b5": function (t, e, r) {
  "use strict";

  var a = r("3925"),
    n = r.n(a);
  n.a;
},
  // Baseline module 3925 in js/resourcePoolSet~f71cff67.61b8bdeb.js:1:160
  "0:3925": function (t, e, r) {},
  // Baseline module db75 in js/resourcePoolSet~f71cff67.61b8bdeb.js:1:4584
  "0:db75": function (t, e, r) {
  "use strict";

  r.d(e, "e", function () {
    return n;
  }), r.d(e, "f", function () {
    return u;
  }), r.d(e, "d", function () {
    return o;
  }), r.d(e, "c", function () {
    return s;
  }), r.d(e, "z", function () {
    return i;
  }), r.d(e, "l", function () {
    return c;
  }), r.d(e, "o", function () {
    return l;
  }), r.d(e, "b", function () {
    return d;
  }), r.d(e, "x", function () {
    return f;
  }), r.d(e, "y", function () {
    return m;
  }), r.d(e, "h", function () {
    return p;
  }), r.d(e, "i", function () {
    return b;
  }), r.d(e, "k", function () {
    return g;
  }), r.d(e, "w", function () {
    return h;
  }), r.d(e, "s", function () {
    return w;
  }), r.d(e, "g", function () {
    return O;
  }), r.d(e, "t", function () {
    return v;
  }), r.d(e, "n", function () {
    return j;
  }), r.d(e, "u", function () {
    return k;
  }), r.d(e, "v", function () {
    return x;
  }), r.d(e, "p", function () {
    return D;
  }), r.d(e, "a", function () {
    return _;
  }), r.d(e, "q", function () {
    return y;
  }), r.d(e, "r", function () {
    return $;
  }), r.d(e, "m", function () {
    return T;
  }), r.d(e, "j", function () {
    return L;
  });
  var a = r("a27e");
  function n(t) {
    return Object(a["a"])({
      url: "agent/order",
      params: t
    });
  }
  function u(t) {
    return Object(a["a"])({
      url: "agent/products",
      params: t
    });
  }
  function o(t) {
    return Object(a["a"])({
      url: "agent/inspectionlists",
      params: t
    });
  }
  function s(t) {
    return Object(a["a"])({
      url: "agent/inspectionip",
      params: t
    });
  }
  function i(t) {
    return Object(a["a"])({
      url: "agent/resourceinspection",
      method: "post",
      data: t
    });
  }
  function c(t) {
    return Object(a["a"])({
      url: "agent/inspectiondetail",
      params: t
    });
  }
  function l(t) {
    return Object(a["a"])({
      url: "agent/refund",
      method: "post",
      data: t
    });
  }
  function d(t) {
    return Object(a["a"])({
      url: "agent/aftersale",
      method: "post",
      data: t
    });
  }
  function f(t) {
    return Object(a["a"])({
      url: "agent/unaftersale",
      method: "post",
      data: t
    });
  }
  function m(t) {
    return Object(a["a"])({
      url: "agent/host",
      params: t
    });
  }
  function p() {
    return Object(a["a"])({
      url: "agent/baseinfo",
      method: "get"
    });
  }
  function b(t) {
    return Object(a["a"])({
      url: "agent/consumption",
      method: "get",
      params: t
    });
  }
  function g(t) {
    return Object(a["a"])({
      url: "agent/income",
      method: "get",
      params: t
    });
  }
  function h(t) {
    return Object(a["a"])({
      url: "agent/tickets",
      method: "get",
      params: t
    });
  }
  function w() {
    return Object(a["a"])({
      url: "agent/resourceinfo",
      method: "get"
    });
  }
  function O(t) {
    return Object(a["a"])({
      url: "agent/resourceinfo",
      method: "post",
      data: t
    });
  }
  function v(t) {
    return Object(a["a"])({
      url: "agent/resourceticketopen",
      method: "post",
      data: t
    });
  }
  function j() {
    return Object(a["a"])({
      url: "agent/linktoresource",
      method: "post"
    });
  }
  function k(t) {
    return Object(a["a"])({
      url: "agent/runmaplists",
      method: "get",
      params: t
    });
  }
  function x() {
    return Object(a["a"])({
      url: "agent/ordersearchpage"
    });
  }
  function D(t) {
    return Object(a["a"])({
      url: "agent/refundDetail?id=".concat(t)
    });
  }
  function _(t) {
    return Object(a["a"])({
      url: "agent/afterSaleDetail?id=".concat(t)
    });
  }
  function y(t) {
    return Object(a["a"])({
      url: "agent/renew",
      params: t
    });
  }
  function $() {
    return Object(a["a"])({
      url: "agent/renewsearchpage"
    });
  }
  function T(t) {
    return Object(a["a"])({
      url: "agent/agentLogs",
      params: t
    });
  }
  function L(t) {
    return Object(a["a"])({
      url: "agent/evaluation",
      method: "POST",
      data: t
    });
  }
},
}
