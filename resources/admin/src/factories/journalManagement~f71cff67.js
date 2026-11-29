export default {
  // Baseline module db75 in js/journalManagement~f71cff67.58929a43.js:1:3388
  "0:db75": function (t, e, n) {
  "use strict";

  n.d(e, "e", function () {
    return r;
  }), n.d(e, "f", function () {
    return o;
  }), n.d(e, "d", function () {
    return u;
  }), n.d(e, "c", function () {
    return c;
  }), n.d(e, "z", function () {
    return i;
  }), n.d(e, "l", function () {
    return l;
  }), n.d(e, "o", function () {
    return s;
  }), n.d(e, "b", function () {
    return d;
  }), n.d(e, "x", function () {
    return f;
  }), n.d(e, "y", function () {
    return m;
  }), n.d(e, "h", function () {
    return p;
  }), n.d(e, "i", function () {
    return g;
  }), n.d(e, "k", function () {
    return b;
  }), n.d(e, "w", function () {
    return h;
  }), n.d(e, "s", function () {
    return j;
  }), n.d(e, "g", function () {
    return v;
  }), n.d(e, "t", function () {
    return O;
  }), n.d(e, "n", function () {
    return D;
  }), n.d(e, "u", function () {
    return w;
  }), n.d(e, "v", function () {
    return k;
  }), n.d(e, "p", function () {
    return _;
  }), n.d(e, "a", function () {
    return C;
  }), n.d(e, "q", function () {
    return L;
  }), n.d(e, "r", function () {
    return x;
  }), n.d(e, "m", function () {
    return y;
  }), n.d(e, "j", function () {
    return z;
  });
  var a = n("a27e");
  function r(t) {
    return Object(a["a"])({
      url: "agent/order",
      params: t
    });
  }
  function o(t) {
    return Object(a["a"])({
      url: "agent/products",
      params: t
    });
  }
  function u(t) {
    return Object(a["a"])({
      url: "agent/inspectionlists",
      params: t
    });
  }
  function c(t) {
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
  function l(t) {
    return Object(a["a"])({
      url: "agent/inspectiondetail",
      params: t
    });
  }
  function s(t) {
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
  function g(t) {
    return Object(a["a"])({
      url: "agent/consumption",
      method: "get",
      params: t
    });
  }
  function b(t) {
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
  function j() {
    return Object(a["a"])({
      url: "agent/resourceinfo",
      method: "get"
    });
  }
  function v(t) {
    return Object(a["a"])({
      url: "agent/resourceinfo",
      method: "post",
      data: t
    });
  }
  function O(t) {
    return Object(a["a"])({
      url: "agent/resourceticketopen",
      method: "post",
      data: t
    });
  }
  function D() {
    return Object(a["a"])({
      url: "agent/linktoresource",
      method: "post"
    });
  }
  function w(t) {
    return Object(a["a"])({
      url: "agent/runmaplists",
      method: "get",
      params: t
    });
  }
  function k() {
    return Object(a["a"])({
      url: "agent/ordersearchpage"
    });
  }
  function _(t) {
    return Object(a["a"])({
      url: "agent/refundDetail?id=".concat(t)
    });
  }
  function C(t) {
    return Object(a["a"])({
      url: "agent/afterSaleDetail?id=".concat(t)
    });
  }
  function L(t) {
    return Object(a["a"])({
      url: "agent/renew",
      params: t
    });
  }
  function x() {
    return Object(a["a"])({
      url: "agent/renewsearchpage"
    });
  }
  function y(t) {
    return Object(a["a"])({
      url: "agent/agentLogs",
      params: t
    });
  }
  function z(t) {
    return Object(a["a"])({
      url: "agent/evaluation",
      method: "POST",
      data: t
    });
  }
},
}
