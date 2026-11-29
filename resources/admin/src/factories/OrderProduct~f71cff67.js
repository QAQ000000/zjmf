export default {
  // Baseline module 43f7 in js/OrderProduct~f71cff67.677ac9b9.js:1:93
  "0:43f7": function (t, e, n) {},
  // Baseline module ac7a in js/OrderProduct~f71cff67.677ac9b9.js:1:2471
  "0:ac7a": function (t, e, n) {
  "use strict";

  var r = n("43f7"),
    a = n.n(r);
  a.a;
},
  // Baseline module ce3c in js/OrderProduct~f71cff67.677ac9b9.js:1:2535
  "0:ce3c": function (t, e, n) {
  "use strict";

  n.d(e, "a", function () {
    return a;
  }), n.d(e, "b", function () {
    return o;
  }), n.d(e, "f", function () {
    return i;
  }), n.d(e, "e", function () {
    return c;
  }), n.d(e, "i", function () {
    return s;
  }), n.d(e, "g", function () {
    return u;
  }), n.d(e, "c", function () {
    return l;
  }), n.d(e, "d", function () {
    return d;
  }), n.d(e, "h", function () {
    return m;
  });
  var r = n("a27e");
  function a(t) {
    return Object(r["a"])({
      url: "config_general/getConfig",
      method: "post",
      data: t
    });
  }
  function o(t) {
    return Object(r["a"])({
      url: "config_general/getConfigOption",
      method: "post",
      data: t
    });
  }
  function i(t) {
    return Object(r["a"])({
      url: "config_general/newGeneral",
      method: "post",
      data: t
    });
  }
  function c() {
    return Object(r["a"])({
      url: "contract/setting"
    });
  }
  function s(t) {
    return Object(r["a"])({
      url: "contract/setting",
      method: "post",
      data: t
    });
  }
  function u(t) {
    return Object(r["a"])({
      url: "config_general/debugmodel",
      method: "post",
      data: t
    });
  }
  function l() {
    return Object(r["a"])({
      url: "config_general/debugmodel"
    });
  }
  function d() {
    return Object(r["a"])({
      url: "config_general/new_login"
    });
  }
  function m(t) {
    return Object(r["a"])({
      url: "config_general/new_login",
      method: "post",
      data: t
    });
  }
},
}
