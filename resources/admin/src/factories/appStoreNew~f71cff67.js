export default {
  // Baseline module 7469 in js/appStoreNew~f71cff67.de009c86.js:1:10755
  "0:7469": function (t, e, a) {
  "use strict";

  var n = a("c0cf"),
    s = a.n(n);
  s.a;
},
  // Baseline module 7df6 in js/appStoreNew~f71cff67.de009c86.js:1:10821
  "0:7df6": function (t, e, a) {},
  // Baseline module 8ff8 in js/appStoreNew~f71cff67.de009c86.js:1:10846
  "0:8ff8": function (t, e, a) {
  t.exports = a.p + "img/app_store_title.b1856695.svg";
},
  // Baseline module 91da in js/appStoreNew~f71cff67.de009c86.js:1:10919
  "0:91da": function (t, e, a) {
  "use strict";

  var n = a("7df6"),
    s = a.n(n);
  s.a;
},
  // Baseline module a3ab in js/appStoreNew~f71cff67.de009c86.js:1:10983
  "0:a3ab": function (t, e, a) {
  "use strict";

  a.d(e, "h", function () {
    return s;
  }), a.d(e, "c", function () {
    return r;
  }), a.d(e, "f", function () {
    return i;
  }), a.d(e, "e", function () {
    return o;
  }), a.d(e, "m", function () {
    return l;
  }), a.d(e, "j", function () {
    return c;
  }), a.d(e, "b", function () {
    return u;
  }), a.d(e, "d", function () {
    return p;
  }), a.d(e, "g", function () {
    return d;
  }), a.d(e, "k", function () {
    return m;
  }), a.d(e, "l", function () {
    return h;
  }), a.d(e, "i", function () {
    return f;
  }), a.d(e, "a", function () {
    return g;
  });
  var n = a("a27e");
  function s(t) {
    return Object(n["a"])({
      url: "app_store/login",
      method: "post",
      data: t
    });
  }
  function r(t) {
    return Object(n["a"])({
      url: "app_store/app/".concat(t, "/buy")
    });
  }
  function i(t) {
    return Object(n["a"])({
      url: "app_store/app/".concat(t.id, "/get_total"),
      method: "post",
      data: {
        billingcycle: t.billingcycle
      }
    });
  }
  function o(t) {
    return Object(n["a"])({
      url: "app_store/app/".concat(t.id, "/create_invoice"),
      method: "post",
      data: t.data
    });
  }
  function l(t) {
    return Object(n["a"])({
      url: "app_store/use_credit_page",
      method: "post",
      data: t
    });
  }
  function c(t) {
    return Object(n["a"])({
      url: "app_store/start_pay",
      method: "post",
      data: t
    });
  }
  function u(t) {
    return Object(n["a"])({
      url: "app_store/apply_credit",
      method: "post",
      data: t
    });
  }
  function p(t) {
    return Object(n["a"])({
      url: "app_store/check_order",
      method: "post",
      data: t
    });
  }
  function d(t) {
    return Object(n["a"])({
      url: "app_store/app/".concat(t, "/install"),
      method: "post"
    });
  }
  function m(t) {
    return Object(n["a"])({
      url: "app_store/app/".concat(t, "/uninstall"),
      method: "delete"
    });
  }
  function h(t) {
    return Object(n["a"])({
      url: "app_store/app/".concat(t, "/update"),
      method: "put"
    });
  }
  function f() {
    return Object(n["a"])({
      url: "app_store/logout"
    });
  }
  function g(t) {
    return Object(n["a"])({
      url: "app_store/app/".concat(t)
    });
  }
},
  // Baseline module c0cf in js/appStoreNew~f71cff67.de009c86.js:1:12661
  "0:c0cf": function (t, e, a) {},
}
