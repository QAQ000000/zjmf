export default {
  // Baseline module 22fc in js/WorkOrderDept~f71cff67.a5151496.js:1:94
  "0:22fc": function (t, e, n) {
  "use strict";

  n.d(e, "l", function () {
    return r;
  }), n.d(e, "i", function () {
    return c;
  }), n.d(e, "g", function () {
    return i;
  }), n.d(e, "k", function () {
    return s;
  }), n.d(e, "b", function () {
    return o;
  }), n.d(e, "f", function () {
    return u;
  }), n.d(e, "d", function () {
    return l;
  }), n.d(e, "m", function () {
    return d;
  }), n.d(e, "n", function () {
    return m;
  }), n.d(e, "h", function () {
    return p;
  }), n.d(e, "a", function () {
    return f;
  }), n.d(e, "j", function () {
    return _;
  }), n.d(e, "e", function () {
    return g;
  }), n.d(e, "c", function () {
    return b;
  });
  var a = n("a27e");
  function r() {
    return Object(a["a"])({
      url: "list_ticket_department"
    });
  }
  function c() {
    return Object(a["a"])({
      url: "get_ticket_deliver"
    });
  }
  function i() {
    return Object(a["a"])({
      url: "get_ticket_department"
    });
  }
  function s(t) {
    return Object(a["a"])({
      url: "list_ticket_department/" + t
    });
  }
  function o(t) {
    return Object(a["a"])({
      url: "add_ticket_department",
      method: "post",
      data: t
    });
  }
  function u(t) {
    return Object(a["a"])({
      url: "save_ticket_department",
      method: "post",
      data: t
    });
  }
  function l(t) {
    return Object(a["a"])({
      url: "delete_ticket_department",
      method: "post",
      data: t
    });
  }
  function d(t) {
    return Object(a["a"])({
      url: "movedown_ticket_department",
      method: "post",
      data: t
    });
  }
  function m(t) {
    return Object(a["a"])({
      url: "moveup_ticket_department",
      method: "post",
      data: t
    });
  }
  function p(t) {
    return Object(a["a"])({
      url: "get_custom_param_type",
      method: "get",
      params: t
    });
  }
  function f(t) {
    return Object(a["a"])({
      url: "add_ticket_custom_param",
      method: "get",
      params: t
    });
  }
  function _(t) {
    return Object(a["a"])({
      url: "get_ticket_param_val",
      method: "get",
      params: t
    });
  }
  function g(t) {
    return Object(a["a"])({
      url: "edit_ticket_custom_param",
      method: "get",
      params: t
    });
  }
  function b(t) {
    return Object(a["a"])({
      url: "del_ticket_custom_param",
      method: "get",
      params: t
    });
  }
},
}
