export default {
  // Baseline module 06e7 in js/CustomerAbstractOld~f71cff67.bf42fcb2.js:1:100
  "0:06e7": function (t, e, n) {
  "use strict";

  var a = n("1136"),
    r = n.n(a);
  r.a;
},
  // Baseline module 1136 in js/CustomerAbstractOld~f71cff67.bf42fcb2.js:1:164
  "0:1136": function (t, e, n) {},
  // Baseline module 78e3 in js/CustomerAbstractOld~f71cff67.bf42fcb2.js:1:17974
  "0:78e3": function (t, e, n) {
  "use strict";

  n.d(e, "d", function () {
    return r;
  }), n.d(e, "e", function () {
    return s;
  }), n.d(e, "b", function () {
    return o;
  }), n.d(e, "c", function () {
    return i;
  }), n.d(e, "a", function () {
    return c;
  });
  var a = n("a27e");
  function r(t) {
    return Object(a["a"])({
      url: "cerify_log_list",
      params: t
    });
  }
  function s(t) {
    return Object(a["a"])({
      url: "certifi_status",
      method: "post",
      data: t
    });
  }
  function o(t) {
    return Object(a["a"])({
      url: "cerify_history_log",
      method: "get",
      params: t
    });
  }
  function i(t) {
    return Object(a["a"])({
      url: "authorInfo",
      method: "get",
      params: t
    });
  }
  function c(t) {
    return Object(a["a"])({
      url: "authorSubmit",
      method: "post",
      data: t
    });
  }
},
  // Baseline module f6b0 in js/CustomerAbstractOld~f71cff67.bf42fcb2.js:1:18590
  "0:f6b0": function (t, e, n) {
  "use strict";

  n.d(e, "r", function () {
    return r;
  }), n.d(e, "t", function () {
    return s;
  }), n.d(e, "o", function () {
    return o;
  }), n.d(e, "a", function () {
    return i;
  }), n.d(e, "s", function () {
    return c;
  }), n.d(e, "u", function () {
    return l;
  }), n.d(e, "n", function () {
    return u;
  }), n.d(e, "m", function () {
    return _;
  }), n.d(e, "h", function () {
    return d;
  }), n.d(e, "k", function () {
    return m;
  }), n.d(e, "i", function () {
    return f;
  }), n.d(e, "g", function () {
    return p;
  }), n.d(e, "f", function () {
    return v;
  }), n.d(e, "d", function () {
    return g;
  }), n.d(e, "w", function () {
    return h;
  }), n.d(e, "z", function () {
    return b;
  }), n.d(e, "c", function () {
    return $;
  }), n.d(e, "b", function () {
    return w;
  }), n.d(e, "q", function () {
    return y;
  }), n.d(e, "C", function () {
    return k;
  }), n.d(e, "l", function () {
    return j;
  }), n.d(e, "D", function () {
    return O;
  }), n.d(e, "v", function () {
    return C;
  }), n.d(e, "A", function () {
    return I;
  }), n.d(e, "B", function () {
    return x;
  }), n.d(e, "e", function () {
    return Y;
  }), n.d(e, "x", function () {
    return S;
  }), n.d(e, "p", function () {
    return D;
  }), n.d(e, "j", function () {
    return R;
  }), n.d(e, "y", function () {
    return q;
  });
  var a = n("a27e");
  function r(t) {
    return Object(a["a"])({
      url: "client_list",
      method: "post",
      data: t
    });
  }
  function s(t) {
    return Object(a["a"])({
      url: "summary?client_id=".concat(t)
    });
  }
  function o() {
    return Object(a["a"])({
      url: "create_client"
    });
  }
  function i(t) {
    return Object(a["a"])({
      url: "create_client_post",
      method: "post",
      data: t
    });
  }
  function c(t) {
    return Object(a["a"])({
      url: "profile/".concat(t)
    });
  }
  function l(t, e) {
    return Object(a["a"])({
      url: "profile/getclients/".concat(t),
      params: e
    });
  }
  function u(t) {
    return Object(a["a"])({
      url: "profile_post",
      method: "post",
      data: t
    });
  }
  function _(t) {
    return Object(a["a"])({
      url: "delete_client/".concat(t),
      method: "delete"
    });
  }
  function d(t) {
    return Object(a["a"])({
      url: "close_client/".concat(t),
      method: "post"
    });
  }
  function m(t) {
    return Object(a["a"])({
      url: "user_invoice",
      params: t
    });
  }
  function f(t, e) {
    return Object(a["a"])({
      url: "close_client/".concat(t),
      method: "post",
      data: e
    });
  }
  function p(t) {
    return Object(a["a"])({
      url: "client_ticket",
      params: t
    });
  }
  function v(t) {
    return Object(a["a"])({
      url: "log_record",
      params: t
    });
  }
  function g(t) {
    return Object(a["a"])({
      url: "zjmf_finance_api/logs",
      params: t
    });
  }
  function h(t) {
    return Object(a["a"])({
      url: "login_by_user/" + t,
      method: "post"
    });
  }
  function b(t) {
    return Object(a["a"])({
      url: "certifi_person_detail/".concat(t)
    });
  }
  function $(t) {
    return Object(a["a"])({
      url: "add_user_invoice",
      method: "post",
      data: t
    });
  }
  function w(t) {
    return Object(a["a"])({
      url: "add_recharge_invoice/" + t.uid,
      method: "post",
      data: t
    });
  }
  function y(t) {
    return Object(a["a"])({
      url: "get_user",
      params: t
    });
  }
  function k(t) {
    return Object(a["a"])({
      url: "request_cancel_list",
      params: t
    });
  }
  function j(t) {
    return Object(a["a"])({
      url: "request_cancel_list/".concat(t),
      method: "delete"
    });
  }
  function O(t) {
    return Object(a["a"])({
      url: "searchlist",
      params: {
        value: t
      }
    });
  }
  function C(t) {
    return Object(a["a"])({
      url: "hostbyuid",
      params: t
    });
  }
  function I(t) {
    return Object(a["a"])({
      url: "clients_services/host_batch_renew_page",
      method: "post",
      data: t
    });
  }
  function x(t) {
    return Object(a["a"])({
      url: "clients_services/host_batch_renew",
      method: "post",
      data: t
    });
  }
  function Y(t) {
    return Object(a["a"])({
      url: "clients_services/apply_credit",
      method: "post",
      data: t
    });
  }
  function S(t) {
    return Object(a["a"])({
      url: "invoice/paid",
      method: "post",
      data: t
    });
  }
  function D(t) {
    return Object(a["a"])({
      url: "get_combine_invoices",
      params: t
    });
  }
  function R(t) {
    return Object(a["a"])({
      url: "combine_invoices",
      method: "post",
      data: t
    });
  }
  function q(t) {
    return Object(a["a"])({
      url: "post_client_notes",
      method: "post",
      data: t
    });
  }
},
}
