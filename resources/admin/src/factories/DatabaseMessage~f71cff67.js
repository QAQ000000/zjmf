export default {
  // Baseline module 51bf in js/DatabaseMessage~f71cff67.8d4979ce.js:1:96
  "0:51bf": function (t, e, n) {
  "use strict";

  n.d(e, "l", function () {
    return r;
  }), n.d(e, "h", function () {
    return o;
  }), n.d(e, "c", function () {
    return u;
  }), n.d(e, "j", function () {
    return s;
  }), n.d(e, "f", function () {
    return c;
  }), n.d(e, "i", function () {
    return i;
  }), n.d(e, "d", function () {
    return l;
  }), n.d(e, "g", function () {
    return d;
  }), n.d(e, "b", function () {
    return b;
  }), n.d(e, "e", function () {
    return f;
  }), n.d(e, "n", function () {
    return p;
  }), n.d(e, "o", function () {
    return m;
  }), n.d(e, "m", function () {
    return g;
  }), n.d(e, "p", function () {
    return _;
  }), n.d(e, "a", function () {
    return w;
  }), n.d(e, "q", function () {
    return h;
  }), n.d(e, "k", function () {
    return v;
  });
  var a = n("a27e");
  function r() {
    return Object(a["a"])({
      url: "system/info"
    });
  }
  function o() {
    return Object(a["a"])({
      url: "system/lastversion"
    });
  }
  function u() {
    return Object(a["a"])({
      url: "system/commoninfo"
    });
  }
  function s() {
    return Object(a["a"])({
      url: "system/phpinfo"
    });
  }
  function c() {
    return Object(a["a"])({
      url: "system/databaseinfo"
    });
  }
  function i() {
    return Object(a["a"])({
      url: "system/optimizeTables",
      method: "post"
    });
  }
  function l() {
    return Object(a["a"])({
      url: "system/downdatabackup",
      method: "post",
      responseType: "blob"
    });
  }
  function d() {
    return Object(a["a"])({
      url: "upgrade/version"
    });
  }
  function b() {
    return Object(a["a"])({
      url: "upgrade/checkautoupdate"
    });
  }
  function f() {
    return Object(a["a"])({
      url: "upgrade/autoupdate"
    });
  }
  function p(t) {
    return Object(a["a"])({
      url: "upgrade/checkupdateunzip",
      method: "POST",
      data: t
    });
  }
  function m(t) {
    return Object(a["a"])({
      url: "upgrade/checkupdatecopy",
      method: "POST",
      data: t
    });
  }
  function g(t) {
    return Object(a["a"])({
      url: "system/toggleversion",
      method: "post",
      data: t
    });
  }
  function _() {
    return Object(a["a"])({
      url: "system/updatecontent"
    });
  }
  function w(t) {
    return Object(a["a"])({
      url: "system/license",
      method: "put",
      data: t
    });
  }
  function h() {
    return Object(a["a"])({
      url: "/upgrade/sqlupdate"
    });
  }
  function v() {
    return Object(a["a"])({
      url: "system/authorize"
    });
  }
},
  // Baseline module 99d3c in js/DatabaseMessage~f71cff67.8d4979ce.js:1:1941
  "0:99d3c": function (t, e, n) {},
  // Baseline module c67e in js/DatabaseMessage~f71cff67.8d4979ce.js:1:1964
  "0:c67e": function (t, e, n) {
  "use strict";

  var a = n("99d3c"),
    r = n.n(a);
  r.a;
},
}
