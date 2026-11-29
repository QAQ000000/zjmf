export default {
  // Baseline module 0478 in js/CustomerView~f71cff67.74e75181.js:1:93
  "0:0478": function (e, t, n) {},
  // Baseline module 6e81 in js/CustomerView~f71cff67.74e75181.js:1:13668
  "0:6e81": function (e, t, n) {
  "use strict";

  n.d(t, "e", function () {
    return a;
  }), n.d(t, "h", function () {
    return i;
  }), n.d(t, "i", function () {
    return o;
  }), n.d(t, "c", function () {
    return s;
  }), n.d(t, "f", function () {
    return c;
  }), n.d(t, "j", function () {
    return u;
  }), n.d(t, "d", function () {
    return l;
  }), n.d(t, "a", function () {
    return d;
  }), n.d(t, "g", function () {
    return m;
  }), n.d(t, "b", function () {
    return p;
  });
  var r = n("a27e");
  function a(e, t) {
    return Object(r["a"])({
      url: "clients_services",
      params: {
        uid: e,
        hostselect: t
      }
    });
  }
  function i(e) {
    return Object(r["a"])({
      url: "clients_services/info",
      method: "post",
      data: e
    });
  }
  function o(e) {
    return Object(r["a"])({
      url: "clients_services/transfer",
      method: "post",
      data: e
    });
  }
  function s(e) {
    return Object(r["a"])({
      url: "clients_services/host",
      method: "delete",
      params: {
        hostid: e
      }
    });
  }
  function c(e) {
    return Object(r["a"])({
      url: "clients_services/host_renew",
      params: e
    });
  }
  function u(e) {
    return Object(r["a"])({
      url: "clients_services/upgrade_config",
      method: "post",
      data: e
    });
  }
  function l(e) {
    return Object(r["a"])({
      url: "clients_services/host",
      method: "delete",
      params: e
    });
  }
  function d(e) {
    return Object(r["a"])({
      url: "adminGetLinkAgeList",
      params: e
    });
  }
  function m(e) {
    return Object(r["a"])({
      url: "provision/default",
      method: "post",
      data: e
    });
  }
  function p(e) {
    return Object(r["a"])({
      url: "provision/default",
      method: "post",
      data: e
    });
  }
},
  // Baseline module 7d40 in js/CustomerView~f71cff67.74e75181.js:1:14949
  "0:7d40": function (e, t, n) {
  "use strict";

  var r = n("fb44"),
    a = n.n(r);
  a.a;
},
  // Baseline module 9792 in js/CustomerView~f71cff67.74e75181.js:1:15013
  "0:9792": function (e, t, n) {
  "use strict";

  var r = n("0478"),
    a = n.n(r);
  a.a;
},
  // Baseline module f6b0 in js/CustomerView~f71cff67.74e75181.js:1:15077
  "0:f6b0": function (e, t, n) {
  "use strict";

  n.d(t, "r", function () {
    return a;
  }), n.d(t, "t", function () {
    return i;
  }), n.d(t, "o", function () {
    return o;
  }), n.d(t, "a", function () {
    return s;
  }), n.d(t, "s", function () {
    return c;
  }), n.d(t, "u", function () {
    return u;
  }), n.d(t, "n", function () {
    return l;
  }), n.d(t, "m", function () {
    return d;
  }), n.d(t, "h", function () {
    return m;
  }), n.d(t, "k", function () {
    return p;
  }), n.d(t, "i", function () {
    return f;
  }), n.d(t, "g", function () {
    return h;
  }), n.d(t, "f", function () {
    return v;
  }), n.d(t, "d", function () {
    return _;
  }), n.d(t, "w", function () {
    return b;
  }), n.d(t, "z", function () {
    return g;
  }), n.d(t, "c", function () {
    return w;
  }), n.d(t, "b", function () {
    return y;
  }), n.d(t, "q", function () {
    return I;
  }), n.d(t, "C", function () {
    return k;
  }), n.d(t, "l", function () {
    return O;
  }), n.d(t, "D", function () {
    return x;
  }), n.d(t, "v", function () {
    return $;
  }), n.d(t, "A", function () {
    return j;
  }), n.d(t, "B", function () {
    return S;
  }), n.d(t, "e", function () {
    return q;
  }), n.d(t, "x", function () {
    return P;
  }), n.d(t, "p", function () {
    return D;
  }), n.d(t, "j", function () {
    return R;
  }), n.d(t, "y", function () {
    return N;
  });
  var r = n("a27e");
  function a(e) {
    return Object(r["a"])({
      url: "client_list",
      method: "post",
      data: e
    });
  }
  function i(e) {
    return Object(r["a"])({
      url: "summary?client_id=".concat(e)
    });
  }
  function o() {
    return Object(r["a"])({
      url: "create_client"
    });
  }
  function s(e) {
    return Object(r["a"])({
      url: "create_client_post",
      method: "post",
      data: e
    });
  }
  function c(e) {
    return Object(r["a"])({
      url: "profile/".concat(e)
    });
  }
  function u(e, t) {
    return Object(r["a"])({
      url: "profile/getclients/".concat(e),
      params: t
    });
  }
  function l(e) {
    return Object(r["a"])({
      url: "profile_post",
      method: "post",
      data: e
    });
  }
  function d(e) {
    return Object(r["a"])({
      url: "delete_client/".concat(e),
      method: "delete"
    });
  }
  function m(e) {
    return Object(r["a"])({
      url: "close_client/".concat(e),
      method: "post"
    });
  }
  function p(e) {
    return Object(r["a"])({
      url: "user_invoice",
      params: e
    });
  }
  function f(e, t) {
    return Object(r["a"])({
      url: "close_client/".concat(e),
      method: "post",
      data: t
    });
  }
  function h(e) {
    return Object(r["a"])({
      url: "client_ticket",
      params: e
    });
  }
  function v(e) {
    return Object(r["a"])({
      url: "log_record",
      params: e
    });
  }
  function _(e) {
    return Object(r["a"])({
      url: "zjmf_finance_api/logs",
      params: e
    });
  }
  function b(e) {
    return Object(r["a"])({
      url: "login_by_user/" + e,
      method: "post"
    });
  }
  function g(e) {
    return Object(r["a"])({
      url: "certifi_person_detail/".concat(e)
    });
  }
  function w(e) {
    return Object(r["a"])({
      url: "add_user_invoice",
      method: "post",
      data: e
    });
  }
  function y(e) {
    return Object(r["a"])({
      url: "add_recharge_invoice/" + e.uid,
      method: "post",
      data: e
    });
  }
  function I(e) {
    return Object(r["a"])({
      url: "get_user",
      params: e
    });
  }
  function k(e) {
    return Object(r["a"])({
      url: "request_cancel_list",
      params: e
    });
  }
  function O(e) {
    return Object(r["a"])({
      url: "request_cancel_list/".concat(e),
      method: "delete"
    });
  }
  function x(e) {
    return Object(r["a"])({
      url: "searchlist",
      params: {
        value: e
      }
    });
  }
  function $(e) {
    return Object(r["a"])({
      url: "hostbyuid",
      params: e
    });
  }
  function j(e) {
    return Object(r["a"])({
      url: "clients_services/host_batch_renew_page",
      method: "post",
      data: e
    });
  }
  function S(e) {
    return Object(r["a"])({
      url: "clients_services/host_batch_renew",
      method: "post",
      data: e
    });
  }
  function q(e) {
    return Object(r["a"])({
      url: "clients_services/apply_credit",
      method: "post",
      data: e
    });
  }
  function P(e) {
    return Object(r["a"])({
      url: "invoice/paid",
      method: "post",
      data: e
    });
  }
  function D(e) {
    return Object(r["a"])({
      url: "get_combine_invoices",
      params: e
    });
  }
  function R(e) {
    return Object(r["a"])({
      url: "combine_invoices",
      method: "post",
      data: e
    });
  }
  function N(e) {
    return Object(r["a"])({
      url: "post_client_notes",
      method: "post",
      data: e
    });
  }
},
  // Baseline module fb44 in js/CustomerView~f71cff67.74e75181.js:1:18461
  "0:fb44": function (e, t, n) {},
}
