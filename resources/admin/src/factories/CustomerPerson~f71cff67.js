export default {
  // Baseline module 6a8e in js/CustomerPerson~f71cff67.abc0d2f9.js:1:20655
  "0:6a8e": function (e, t, r) {
  "use strict";

  r.d(t, "f", function () {
    return s;
  }), r.d(t, "g", function () {
    return n;
  }), r.d(t, "d", function () {
    return o;
  }), r.d(t, "c", function () {
    return l;
  }), r.d(t, "b", function () {
    return i;
  }), r.d(t, "e", function () {
    return c;
  }), r.d(t, "h", function () {
    return u;
  }), r.d(t, "j", function () {
    return m;
  }), r.d(t, "i", function () {
    return p;
  }), r.d(t, "a", function () {
    return d;
  });
  var a = r("a27e");
  function s(e, t) {
    return Object(a["a"])({
      url: "common/get_product_list",
      params: {
        type: e,
        id: t
      }
    });
  }
  function n(e) {
    return Object(a["a"])({
      url: "common/get_promo_code",
      params: {
        type: e
      }
    });
  }
  function o() {
    return Object(a["a"])({
      url: "common/get_getways"
    });
  }
  function l(e) {
    return Object(a["a"])({
      url: "common/get_email_tem",
      params: {
        type: e
      }
    });
  }
  function i() {
    return Object(a["a"])({
      url: "common/get_client_groups"
    });
  }
  function c(e) {
    return Object(a["a"])({
      url: "common/host_list",
      params: {
        uid: e
      }
    });
  }
  function u() {
    return Object(a["a"])({
      url: "common/get_sms_country"
    });
  }
  function m() {
    return Object(a["a"])({
      url: "common/product_config_options"
    });
  }
  function p(e) {
    return Object(a["a"])({
      url: "common/get_upstream_ticket_department_list",
      params: {
        id: e
      }
    });
  }
  function d(e) {
    return Object(a["a"])({
      url: "check_product_as",
      method: "post",
      data: e
    });
  }
},
  // Baseline module 769b in js/CustomerPerson~f71cff67.abc0d2f9.js:1:21841
  "0:769b": function (e, t, r) {},
  // Baseline module 89d6 in js/CustomerPerson~f71cff67.abc0d2f9.js:1:21866
  "0:89d6": function (e, t, r) {
  "use strict";

  var a = r("769b"),
    s = r.n(a);
  s.a;
},
  // Baseline module f6b0 in js/CustomerPerson~f71cff67.abc0d2f9.js:1:21930
  "0:f6b0": function (e, t, r) {
  "use strict";

  r.d(t, "r", function () {
    return s;
  }), r.d(t, "t", function () {
    return n;
  }), r.d(t, "o", function () {
    return o;
  }), r.d(t, "a", function () {
    return l;
  }), r.d(t, "s", function () {
    return i;
  }), r.d(t, "u", function () {
    return c;
  }), r.d(t, "n", function () {
    return u;
  }), r.d(t, "m", function () {
    return m;
  }), r.d(t, "h", function () {
    return p;
  }), r.d(t, "k", function () {
    return d;
  }), r.d(t, "i", function () {
    return f;
  }), r.d(t, "g", function () {
    return g;
  }), r.d(t, "f", function () {
    return _;
  }), r.d(t, "d", function () {
    return b;
  }), r.d(t, "w", function () {
    return h;
  }), r.d(t, "z", function () {
    return v;
  }), r.d(t, "c", function () {
    return y;
  }), r.d(t, "b", function () {
    return w;
  }), r.d(t, "q", function () {
    return $;
  }), r.d(t, "C", function () {
    return F;
  }), r.d(t, "l", function () {
    return x;
  }), r.d(t, "D", function () {
    return k;
  }), r.d(t, "v", function () {
    return O;
  }), r.d(t, "A", function () {
    return j;
  }), r.d(t, "B", function () {
    return z;
  }), r.d(t, "e", function () {
    return C;
  }), r.d(t, "x", function () {
    return q;
  }), r.d(t, "p", function () {
    return R;
  }), r.d(t, "j", function () {
    return S;
  }), r.d(t, "y", function () {
    return A;
  });
  var a = r("a27e");
  function s(e) {
    return Object(a["a"])({
      url: "client_list",
      method: "post",
      data: e
    });
  }
  function n(e) {
    return Object(a["a"])({
      url: "summary?client_id=".concat(e)
    });
  }
  function o() {
    return Object(a["a"])({
      url: "create_client"
    });
  }
  function l(e) {
    return Object(a["a"])({
      url: "create_client_post",
      method: "post",
      data: e
    });
  }
  function i(e) {
    return Object(a["a"])({
      url: "profile/".concat(e)
    });
  }
  function c(e, t) {
    return Object(a["a"])({
      url: "profile/getclients/".concat(e),
      params: t
    });
  }
  function u(e) {
    return Object(a["a"])({
      url: "profile_post",
      method: "post",
      data: e
    });
  }
  function m(e) {
    return Object(a["a"])({
      url: "delete_client/".concat(e),
      method: "delete"
    });
  }
  function p(e) {
    return Object(a["a"])({
      url: "close_client/".concat(e),
      method: "post"
    });
  }
  function d(e) {
    return Object(a["a"])({
      url: "user_invoice",
      params: e
    });
  }
  function f(e, t) {
    return Object(a["a"])({
      url: "close_client/".concat(e),
      method: "post",
      data: t
    });
  }
  function g(e) {
    return Object(a["a"])({
      url: "client_ticket",
      params: e
    });
  }
  function _(e) {
    return Object(a["a"])({
      url: "log_record",
      params: e
    });
  }
  function b(e) {
    return Object(a["a"])({
      url: "zjmf_finance_api/logs",
      params: e
    });
  }
  function h(e) {
    return Object(a["a"])({
      url: "login_by_user/" + e,
      method: "post"
    });
  }
  function v(e) {
    return Object(a["a"])({
      url: "certifi_person_detail/".concat(e)
    });
  }
  function y(e) {
    return Object(a["a"])({
      url: "add_user_invoice",
      method: "post",
      data: e
    });
  }
  function w(e) {
    return Object(a["a"])({
      url: "add_recharge_invoice/" + e.uid,
      method: "post",
      data: e
    });
  }
  function $(e) {
    return Object(a["a"])({
      url: "get_user",
      params: e
    });
  }
  function F(e) {
    return Object(a["a"])({
      url: "request_cancel_list",
      params: e
    });
  }
  function x(e) {
    return Object(a["a"])({
      url: "request_cancel_list/".concat(e),
      method: "delete"
    });
  }
  function k(e) {
    return Object(a["a"])({
      url: "searchlist",
      params: {
        value: e
      }
    });
  }
  function O(e) {
    return Object(a["a"])({
      url: "hostbyuid",
      params: e
    });
  }
  function j(e) {
    return Object(a["a"])({
      url: "clients_services/host_batch_renew_page",
      method: "post",
      data: e
    });
  }
  function z(e) {
    return Object(a["a"])({
      url: "clients_services/host_batch_renew",
      method: "post",
      data: e
    });
  }
  function C(e) {
    return Object(a["a"])({
      url: "clients_services/apply_credit",
      method: "post",
      data: e
    });
  }
  function q(e) {
    return Object(a["a"])({
      url: "invoice/paid",
      method: "post",
      data: e
    });
  }
  function R(e) {
    return Object(a["a"])({
      url: "get_combine_invoices",
      params: e
    });
  }
  function S(e) {
    return Object(a["a"])({
      url: "combine_invoices",
      method: "post",
      data: e
    });
  }
  function A(e) {
    return Object(a["a"])({
      url: "post_client_notes",
      method: "post",
      data: e
    });
  }
},
}
