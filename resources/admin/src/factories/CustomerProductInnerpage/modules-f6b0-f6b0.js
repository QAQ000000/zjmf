  // Baseline module f6b0 in js/CustomerProductInnerpage~31ecd969.847eef89.js:1:22604
  "0:f6b0": function (t, n, e) {
  "use strict";

  e.d(n, "r", function () {
    return u;
  }), e.d(n, "t", function () {
    return c;
  }), e.d(n, "o", function () {
    return i;
  }), e.d(n, "a", function () {
    return o;
  }), e.d(n, "s", function () {
    return a;
  }), e.d(n, "u", function () {
    return d;
  }), e.d(n, "n", function () {
    return A;
  }), e.d(n, "m", function () {
    return m;
  }), e.d(n, "h", function () {
    return s;
  }), e.d(n, "k", function () {
    return l;
  }), e.d(n, "i", function () {
    return b;
  }), e.d(n, "g", function () {
    return f;
  }), e.d(n, "f", function () {
    return p;
  }), e.d(n, "d", function () {
    return g;
  }), e.d(n, "w", function () {
    return j;
  }), e.d(n, "z", function () {
    return O;
  }), e.d(n, "c", function () {
    return M;
  }), e.d(n, "b", function () {
    return I;
  }), e.d(n, "q", function () {
    return h;
  }), e.d(n, "C", function () {
    return G;
  }), e.d(n, "l", function () {
    return R;
  }), e.d(n, "D", function () {
    return D;
  }), e.d(n, "v", function () {
    return N;
  }), e.d(n, "A", function () {
    return E;
  }), e.d(n, "B", function () {
    return Z;
  }), e.d(n, "e", function () {
    return U;
  }), e.d(n, "x", function () {
    return Q;
  }), e.d(n, "p", function () {
    return Y;
  }), e.d(n, "j", function () {
    return v;
  }), e.d(n, "y", function () {
    return w;
  });
  var r = e("a27e");
  function u(t) {
    return Object(r["a"])({
      url: "client_list",
      method: "post",
      data: t
    });
  }
  function c(t) {
    return Object(r["a"])({
      url: "summary?client_id=".concat(t)
    });
  }
  function i() {
    return Object(r["a"])({
      url: "create_client"
    });
  }
  function o(t) {
    return Object(r["a"])({
      url: "create_client_post",
      method: "post",
      data: t
    });
  }
  function a(t) {
    return Object(r["a"])({
      url: "profile/".concat(t)
    });
  }
  function d(t, n) {
    return Object(r["a"])({
      url: "profile/getclients/".concat(t),
      params: n
    });
  }
  function A(t) {
    return Object(r["a"])({
      url: "profile_post",
      method: "post",
      data: t
    });
  }
  function m(t) {
    return Object(r["a"])({
      url: "delete_client/".concat(t),
      method: "delete"
    });
  }
  function s(t) {
    return Object(r["a"])({
      url: "close_client/".concat(t),
      method: "post"
    });
  }
  function l(t) {
    return Object(r["a"])({
      url: "user_invoice",
      params: t
    });
  }
  function b(t, n) {
    return Object(r["a"])({
      url: "close_client/".concat(t),
      method: "post",
      data: n
    });
  }
  function f(t) {
    return Object(r["a"])({
      url: "client_ticket",
      params: t
    });
  }
  function p(t) {
    return Object(r["a"])({
      url: "log_record",
      params: t
    });
  }
  function g(t) {
    return Object(r["a"])({
      url: "zjmf_finance_api/logs",
      params: t
    });
  }
  function j(t) {
    return Object(r["a"])({
      url: "login_by_user/" + t,
      method: "post"
    });
  }
  function O(t) {
    return Object(r["a"])({
      url: "certifi_person_detail/".concat(t)
    });
  }
  function M(t) {
    return Object(r["a"])({
      url: "add_user_invoice",
      method: "post",
      data: t
    });
  }
  function I(t) {
    return Object(r["a"])({
      url: "add_recharge_invoice/" + t.uid,
      method: "post",
      data: t
    });
  }
  function h(t) {
    return Object(r["a"])({
      url: "get_user",
      params: t
    });
  }
  function G(t) {
    return Object(r["a"])({
      url: "request_cancel_list",
      params: t
    });
  }
  function R(t) {
    return Object(r["a"])({
      url: "request_cancel_list/".concat(t),
      method: "delete"
    });
  }
  function D(t) {
    return Object(r["a"])({
      url: "searchlist",
      params: {
        value: t
      }
    });
  }
  function N(t) {
    return Object(r["a"])({
      url: "hostbyuid",
      params: t
    });
  }
  function E(t) {
    return Object(r["a"])({
      url: "clients_services/host_batch_renew_page",
      method: "post",
      data: t
    });
  }
  function Z(t) {
    return Object(r["a"])({
      url: "clients_services/host_batch_renew",
      method: "post",
      data: t
    });
  }
  function U(t) {
    return Object(r["a"])({
      url: "clients_services/apply_credit",
      method: "post",
      data: t
    });
  }
  function Q(t) {
    return Object(r["a"])({
      url: "invoice/paid",
      method: "post",
      data: t
    });
  }
  function Y(t) {
    return Object(r["a"])({
      url: "get_combine_invoices",
      params: t
    });
  }
  function v(t) {
    return Object(r["a"])({
      url: "combine_invoices",
      method: "post",
      data: t
    });
  }
  function w(t) {
    return Object(r["a"])({
      url: "post_client_notes",
      method: "post",
      data: t
    });
  }
},
