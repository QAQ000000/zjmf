export default {
  // Baseline module 660a in js/assistDetail~f71cff67.8995b52e.js:1:93
  "0:660a": function (t, a, s) {},
  // Baseline module 6fb1 in js/assistDetail~f71cff67.8995b52e.js:1:118
  "0:6fb1": function (t, a, s) {
  "use strict";

  var e = s("660a"),
    n = s.n(e);
  n.a;
},
  // Baseline module db75 in js/assistDetail~f71cff67.8995b52e.js:1:7892
  "0:db75": function (t, a, s) {
  "use strict";

  s.d(a, "e", function () {
    return n;
  }), s.d(a, "f", function () {
    return l;
  }), s.d(a, "d", function () {
    return c;
  }), s.d(a, "c", function () {
    return r;
  }), s.d(a, "z", function () {
    return i;
  }), s.d(a, "l", function () {
    return u;
  }), s.d(a, "o", function () {
    return o;
  }), s.d(a, "b", function () {
    return p;
  }), s.d(a, "x", function () {
    return d;
  }), s.d(a, "y", function () {
    return m;
  }), s.d(a, "h", function () {
    return b;
  }), s.d(a, "i", function () {
    return f;
  }), s.d(a, "k", function () {
    return _;
  }), s.d(a, "w", function () {
    return v;
  }), s.d(a, "s", function () {
    return g;
  }), s.d(a, "g", function () {
    return C;
  }), s.d(a, "t", function () {
    return h;
  }), s.d(a, "n", function () {
    return w;
  }), s.d(a, "u", function () {
    return x;
  }), s.d(a, "v", function () {
    return j;
  }), s.d(a, "p", function () {
    return O;
  }), s.d(a, "a", function () {
    return k;
  }), s.d(a, "q", function () {
    return y;
  }), s.d(a, "r", function () {
    return Y;
  }), s.d(a, "m", function () {
    return D;
  }), s.d(a, "j", function () {
    return X;
  });
  var e = s("a27e");
  function n(t) {
    return Object(e["a"])({
      url: "agent/order",
      params: t
    });
  }
  function l(t) {
    return Object(e["a"])({
      url: "agent/products",
      params: t
    });
  }
  function c(t) {
    return Object(e["a"])({
      url: "agent/inspectionlists",
      params: t
    });
  }
  function r(t) {
    return Object(e["a"])({
      url: "agent/inspectionip",
      params: t
    });
  }
  function i(t) {
    return Object(e["a"])({
      url: "agent/resourceinspection",
      method: "post",
      data: t
    });
  }
  function u(t) {
    return Object(e["a"])({
      url: "agent/inspectiondetail",
      params: t
    });
  }
  function o(t) {
    return Object(e["a"])({
      url: "agent/refund",
      method: "post",
      data: t
    });
  }
  function p(t) {
    return Object(e["a"])({
      url: "agent/aftersale",
      method: "post",
      data: t
    });
  }
  function d(t) {
    return Object(e["a"])({
      url: "agent/unaftersale",
      method: "post",
      data: t
    });
  }
  function m(t) {
    return Object(e["a"])({
      url: "agent/host",
      params: t
    });
  }
  function b() {
    return Object(e["a"])({
      url: "agent/baseinfo",
      method: "get"
    });
  }
  function f(t) {
    return Object(e["a"])({
      url: "agent/consumption",
      method: "get",
      params: t
    });
  }
  function _(t) {
    return Object(e["a"])({
      url: "agent/income",
      method: "get",
      params: t
    });
  }
  function v(t) {
    return Object(e["a"])({
      url: "agent/tickets",
      method: "get",
      params: t
    });
  }
  function g() {
    return Object(e["a"])({
      url: "agent/resourceinfo",
      method: "get"
    });
  }
  function C(t) {
    return Object(e["a"])({
      url: "agent/resourceinfo",
      method: "post",
      data: t
    });
  }
  function h(t) {
    return Object(e["a"])({
      url: "agent/resourceticketopen",
      method: "post",
      data: t
    });
  }
  function w() {
    return Object(e["a"])({
      url: "agent/linktoresource",
      method: "post"
    });
  }
  function x(t) {
    return Object(e["a"])({
      url: "agent/runmaplists",
      method: "get",
      params: t
    });
  }
  function j() {
    return Object(e["a"])({
      url: "agent/ordersearchpage"
    });
  }
  function O(t) {
    return Object(e["a"])({
      url: "agent/refundDetail?id=".concat(t)
    });
  }
  function k(t) {
    return Object(e["a"])({
      url: "agent/afterSaleDetail?id=".concat(t)
    });
  }
  function y(t) {
    return Object(e["a"])({
      url: "agent/renew",
      params: t
    });
  }
  function Y() {
    return Object(e["a"])({
      url: "agent/renewsearchpage"
    });
  }
  function D(t) {
    return Object(e["a"])({
      url: "agent/agentLogs",
      params: t
    });
  }
  function X(t) {
    return Object(e["a"])({
      url: "agent/evaluation",
      method: "POST",
      data: t
    });
  }
},
}
