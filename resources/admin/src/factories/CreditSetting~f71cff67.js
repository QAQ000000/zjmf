export default {
  // Baseline module 48e5 in js/CreditSetting~f71cff67.1bc7d0a6.js:1:6169
  "0:48e5": function (t, e, i) {
  "use strict";

  i.d(e, "c", function () {
    return l;
  }), i.d(e, "d", function () {
    return _;
  }), i.d(e, "a", function () {
    return r;
  }), i.d(e, "b", function () {
    return d;
  }), i.d(e, "e", function () {
    return s;
  });
  var a = i("a27e");
  function l(t) {
    return Object(a["a"])({
      url: "credit_limit/list",
      method: "get",
      params: t
    });
  }
  function _(t) {
    return Object(a["a"])({
      url: "credit_limit/user_invoice",
      method: "get",
      params: t
    });
  }
  function r(t) {
    return Object(a["a"])({
      url: "credit_limit/client_list",
      method: "get",
      params: t
    });
  }
  function d(t) {
    return Object(a["a"])({
      url: "credit_limit/config",
      method: "get",
      params: t
    });
  }
  function s(t) {
    return Object(a["a"])({
      url: "credit_limit/config",
      method: "post",
      data: t
    });
  }
},
  // Baseline module 847a in js/CreditSetting~f71cff67.1bc7d0a6.js:1:6836
  "0:847a": function (t, e, i) {},
  // Baseline module 88d1 in js/CreditSetting~f71cff67.1bc7d0a6.js:1:6861
  "0:88d1": function (t, e, i) {
  "use strict";

  var a = i("847a"),
    l = i.n(a);
  l.a;
},
}
