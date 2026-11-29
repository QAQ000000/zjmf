export default {
  // Baseline module 224c in js/PermissionsManagment~f71cff67.f7aac5d3.js:1:101
  "0:224c": function (e, t, a) {
  "use strict";

  a.d(t, "f", function () {
    return r;
  }), a.d(t, "g", function () {
    return l;
  }), a.d(t, "a", function () {
    return o;
  }), a.d(t, "d", function () {
    return s;
  }), a.d(t, "e", function () {
    return i;
  }), a.d(t, "c", function () {
    return c;
  }), a.d(t, "b", function () {
    return u;
  });
  var n = a("a27e");
  function r() {
    return Object(n["a"])({
      url: "rbac",
      method: "get"
    });
  }
  function l() {
    return Object(n["a"])({
      url: "rbac/role_page",
      method: "get"
    });
  }
  function o(e) {
    return Object(n["a"])({
      url: "rbac",
      method: "post",
      data: e
    });
  }
  function s(e) {
    return Object(n["a"])({
      url: "rbac/" + e,
      method: "get"
    });
  }
  function i(e) {
    return Object(n["a"])({
      url: "rbac/edit",
      method: "post",
      data: e
    });
  }
  function c(e) {
    return Object(n["a"])({
      url: "rbac/" + e + "/",
      method: "delete"
    });
  }
  function u(e) {
    return Object(n["a"])({
      url: "rbac/copyRole",
      method: "post",
      data: e
    });
  }
},
}
