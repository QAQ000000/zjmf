export default {
  // Baseline module 01a6 in js/appDetail~appInner~f71cff67.83c3551c.js:1:99
  "0:01a6": function (e, t, a) {
  "use strict";

  var n = a("7645"),
    r = a.n(n);
  r.a;
},
  // Baseline module 1e5a in js/appDetail~appInner~f71cff67.83c3551c.js:1:4088
  "0:1e5a": function (e, t, a) {
  e.exports = a.p + "img/wallet.ef8aa46b.png";
},
  // Baseline module 4d03 in js/appDetail~appInner~f71cff67.83c3551c.js:1:11338
  "0:4d03": function (e, t, a) {},
  // Baseline module 7645 in js/appDetail~appInner~f71cff67.83c3551c.js:1:11361
  "0:7645": function (e, t, a) {},
  // Baseline module 7c89 in js/appDetail~appInner~f71cff67.83c3551c.js:1:14428
  "0:7c89": function (e, t, a) {
  "use strict";

  var n = a("4d03"),
    r = a.n(n);
  r.a;
},
  // Baseline module 7df6 in js/appDetail~appInner~f71cff67.83c3551c.js:1:14494
  "0:7df6": function (e, t, a) {},
  // Baseline module 8b91 in js/appDetail~appInner~f71cff67.83c3551c.js:1:14519
  "0:8b91": function (e, t, a) {},
  // Baseline module 91da in js/appDetail~appInner~f71cff67.83c3551c.js:1:23783
  "0:91da": function (e, t, a) {
  "use strict";

  var n = a("7df6"),
    r = a.n(n);
  r.a;
},
  // Baseline module a3ab in js/appDetail~appInner~f71cff67.83c3551c.js:1:23847
  "0:a3ab": function (e, t, a) {
  "use strict";

  a.d(t, "h", function () {
    return r;
  }), a.d(t, "c", function () {
    return s;
  }), a.d(t, "f", function () {
    return i;
  }), a.d(t, "e", function () {
    return c;
  }), a.d(t, "m", function () {
    return o;
  }), a.d(t, "j", function () {
    return l;
  }), a.d(t, "b", function () {
    return u;
  }), a.d(t, "d", function () {
    return p;
  }), a.d(t, "g", function () {
    return d;
  }), a.d(t, "k", function () {
    return f;
  }), a.d(t, "l", function () {
    return m;
  }), a.d(t, "i", function () {
    return b;
  }), a.d(t, "a", function () {
    return h;
  });
  var n = a("a27e");
  function r(e) {
    return Object(n["a"])({
      url: "app_store/login",
      method: "post",
      data: e
    });
  }
  function s(e) {
    return Object(n["a"])({
      url: "app_store/app/".concat(e, "/buy")
    });
  }
  function i(e) {
    return Object(n["a"])({
      url: "app_store/app/".concat(e.id, "/get_total"),
      method: "post",
      data: {
        billingcycle: e.billingcycle
      }
    });
  }
  function c(e) {
    return Object(n["a"])({
      url: "app_store/app/".concat(e.id, "/create_invoice"),
      method: "post",
      data: e.data
    });
  }
  function o(e) {
    return Object(n["a"])({
      url: "app_store/use_credit_page",
      method: "post",
      data: e
    });
  }
  function l(e) {
    return Object(n["a"])({
      url: "app_store/start_pay",
      method: "post",
      data: e
    });
  }
  function u(e) {
    return Object(n["a"])({
      url: "app_store/apply_credit",
      method: "post",
      data: e
    });
  }
  function p(e) {
    return Object(n["a"])({
      url: "app_store/check_order",
      method: "post",
      data: e
    });
  }
  function d(e) {
    return Object(n["a"])({
      url: "app_store/app/".concat(e, "/install"),
      method: "post"
    });
  }
  function f(e) {
    return Object(n["a"])({
      url: "app_store/app/".concat(e, "/uninstall"),
      method: "delete"
    });
  }
  function m(e) {
    return Object(n["a"])({
      url: "app_store/app/".concat(e, "/update"),
      method: "put"
    });
  }
  function b() {
    return Object(n["a"])({
      url: "app_store/logout"
    });
  }
  function h(e) {
    return Object(n["a"])({
      url: "app_store/app/".concat(e)
    });
  }
},
  // Baseline module eb36 in js/appDetail~appInner~f71cff67.83c3551c.js:1:25525
  "0:eb36": function (e, t, a) {
  "use strict";

  var n = a("8b91"),
    r = a.n(n);
  r.a;
},
}
