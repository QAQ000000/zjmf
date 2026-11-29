export default {
  // Baseline module 241f in js/AddSupportTicket~f71cff67.480a5ee3.js:1:97
  "0:241f": function (t, e, r) {
  "use strict";

  var n = r("a9cf"),
    a = r.n(n);
  a.a;
},
  // Baseline module a200 in js/AddSupportTicket~f71cff67.480a5ee3.js:1:10195
  "0:a200": function (t, e, r) {
  "use strict";

  r.d(e, "j", function () {
    return a;
  }), r.d(e, "b", function () {
    return o;
  }), r.d(e, "n", function () {
    return i;
  }), r.d(e, "q", function () {
    return u;
  }), r.d(e, "i", function () {
    return c;
  }), r.d(e, "p", function () {
    return s;
  }), r.d(e, "c", function () {
    return l;
  }), r.d(e, "f", function () {
    return d;
  }), r.d(e, "a", function () {
    return p;
  }), r.d(e, "d", function () {
    return m;
  }), r.d(e, "e", function () {
    return f;
  }), r.d(e, "g", function () {
    return h;
  }), r.d(e, "m", function () {
    return _;
  }), r.d(e, "h", function () {
    return b;
  }), r.d(e, "k", function () {
    return g;
  }), r.d(e, "l", function () {
    return k;
  }), r.d(e, "o", function () {
    return v;
  }), r.d(e, "s", function () {
    return O;
  }), r.d(e, "t", function () {
    return y;
  }), r.d(e, "u", function () {
    return S;
  }), r.d(e, "r", function () {
    return j;
  });
  var n = r("a27e");
  function a(t) {
    return Object(n["a"])({
      url: "add_ticket_page",
      params: t
    });
  }
  function o(t) {
    return Object(n["a"])({
      url: "add_ticket",
      method: "post",
      data: t
    });
  }
  function i(t) {
    return Object(n["a"])({
      url: "list_ticket",
      params: t
    });
  }
  function u(t) {
    return Object(n["a"])({
      url: "reply_ticket",
      method: "post",
      data: t
    });
  }
  function c(t) {
    return Object(n["a"])({
      url: "save_ticket_reply",
      method: "post",
      data: t
    });
  }
  function s(t) {
    return Object(n["a"])({
      url: "merge_ticket",
      method: "post",
      data: t
    });
  }
  function l(t) {
    return Object(n["a"])({
      url: "close_ticket",
      method: "post",
      data: t
    });
  }
  function d(t) {
    return Object(n["a"])({
      url: "delete_ticket",
      method: "post",
      data: t
    });
  }
  function p(t) {
    return Object(n["a"])({
      url: "add_ticket_note",
      method: "post",
      data: t
    });
  }
  function m(t) {
    return Object(n["a"])({
      url: "delete_ticket_note",
      method: "post",
      data: t
    });
  }
  function f(t) {
    return Object(n["a"])({
      url: "delete_ticket_reply",
      method: "post",
      data: t
    });
  }
  function h(t) {
    return Object(n["a"])({
      url: "download_ticket_attachment",
      params: t
    });
  }
  function _(t) {
    return Object(n["a"])({
      url: "list_ticket/" + t,
      method: "post"
    });
  }
  function b(t) {
    return Object(n["a"])({
      url: "save_ticket",
      method: "post",
      data: t
    });
  }
  function g() {
    return Object(n["a"])({
      url: "getClient"
    });
  }
  function k() {
    return Object(n["a"])({
      url: "getTicketDepartment"
    });
  }
  function v(t) {
    return Object(n["a"])({
      url: "hostbyuid",
      params: t
    });
  }
  function O(t) {
    return Object(n["a"])({
      url: "ticket_receive",
      method: "put",
      data: t
    });
  }
  function y(t) {
    return Object(n["a"])({
      url: "ticket_transfer_list",
      params: t
    });
  }
  function S(t) {
    return Object(n["a"])({
      url: "ticket_transfer",
      method: "put",
      data: t
    });
  }
  function j(t) {
    return Object(n["a"])({
      url: "tastes/editUserTanstes",
      method: "post",
      data: t
    });
  }
},
  // Baseline module a9cf in js/AddSupportTicket~f71cff67.480a5ee3.js:1:12554
  "0:a9cf": function (t, e, r) {},
  // Baseline module af9c in js/AddSupportTicket~f71cff67.480a5ee3.js:1:12577
  "0:af9c": function (t, e, r) {
  "use strict";

  r.d(e, "n", function () {
    return a;
  }), r.d(e, "m", function () {
    return o;
  }), r.d(e, "j", function () {
    return i;
  }), r.d(e, "a", function () {
    return u;
  }), r.d(e, "e", function () {
    return c;
  }), r.d(e, "q", function () {
    return s;
  }), r.d(e, "c", function () {
    return l;
  }), r.d(e, "k", function () {
    return d;
  }), r.d(e, "o", function () {
    return p;
  }), r.d(e, "l", function () {
    return m;
  }), r.d(e, "d", function () {
    return f;
  }), r.d(e, "p", function () {
    return h;
  }), r.d(e, "r", function () {
    return _;
  }), r.d(e, "b", function () {
    return b;
  }), r.d(e, "i", function () {
    return g;
  }), r.d(e, "f", function () {
    return k;
  }), r.d(e, "g", function () {
    return v;
  }), r.d(e, "h", function () {
    return O;
  });
  var n = r("a27e");
  function a(t) {
    return Object(n["a"])({
      url: "order/search_page",
      params: t
    });
  }
  function o(t) {
    return Object(n["a"])({
      url: "order/search",
      params: t
    });
  }
  function i(t) {
    return Object(n["a"])({
      url: "order/check",
      method: "post",
      data: t
    });
  }
  function u(t) {
    return Object(n["a"])({
      url: "order/cancel",
      method: "post",
      data: t
    });
  }
  function c(t) {
    return Object(n["a"])({
      url: "orders/delete",
      method: "delete",
      params: t
    });
  }
  function s(t) {
    return Object(n["a"])({
      url: "order/create_page",
      params: t
    });
  }
  function l(t) {
    return Object(n["a"])({
      url: "order/create",
      method: "post",
      data: t
    });
  }
  function d(t) {
    return Object(n["a"])({
      url: "orders/" + t
    });
  }
  function p(t) {
    return Object(n["a"])({
      url: "orders/set_config",
      params: t
    });
  }
  function m(t) {
    return Object(n["a"])({
      url: "get_total",
      method: "post",
      data: t
    });
  }
  function f(t) {
    return Object(n["a"])({
      url: "order/save_promo_code",
      method: "post",
      data: t
    });
  }
  function h(t) {
    return Object(n["a"])({
      url: "orders/active",
      method: "post",
      data: t
    });
  }
  function _() {
    return Object(n["a"])({
      url: "order/promo_code_page"
    });
  }
  function b(t) {
    return Object(n["a"])({
      url: "orders/change_status",
      method: "post",
      data: t
    });
  }
  function g(t) {
    return Object(n["a"])({
      url: "order/order_commission",
      method: "post",
      data: t
    });
  }
  function k(t) {
    return Object(n["a"])({
      url: "order/getclients",
      params: {
        username: t
      }
    });
  }
  function v(t) {
    return Object(n["a"])({
      url: "invoice/renew",
      method: "get",
      params: t
    });
  }
  function O(t) {
    return Object(n["a"])({
      url: "zjmf_finance_api/renew",
      method: "get",
      params: t
    });
  }
},
}
