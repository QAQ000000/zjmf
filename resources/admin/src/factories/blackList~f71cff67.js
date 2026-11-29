export default {
  // Baseline module c9da in js/blackList~f71cff67.91965b32.js:1:2521
  "0:c9da": function (t, e, a) {
  "use strict";

  a.d(e, "e", function () {
    return r;
  }), a.d(e, "c", function () {
    return l;
  }), a.d(e, "h", function () {
    return c;
  }), a.d(e, "a", function () {
    return i;
  }), a.d(e, "d", function () {
    return o;
  }), a.d(e, "b", function () {
    return s;
  }), a.d(e, "f", function () {
    return u;
  }), a.d(e, "g", function () {
    return d;
  });
  var n = a("a27e");
  function r(t, e) {
    return Object(n["a"])({
      url: "adminuser",
      params: {
        page: e,
        limit: t
      }
    });
  }
  function l(t) {
    return Object(n["a"])({
      url: "adminuser/".concat(t, "/"),
      method: "delete"
    });
  }
  function c(t) {
    return Object(n["a"])({
      url: "adminuser/update",
      method: "post",
      data: t
    });
  }
  function i() {
    return Object(n["a"])({
      url: "create_page"
    });
  }
  function o(t) {
    return Object(n["a"])({
      url: "adminuser/".concat(t),
      method: "get"
    });
  }
  function s(t) {
    return Object(n["a"])({
      url: "adminuser",
      method: "post",
      data: t
    });
  }
  function u() {
    return Object(n["a"])({
      url: "user/get_black_list"
    });
  }
  function d(t) {
    return Object(n["a"])({
      url: "user/remove_black_list",
      method: "post",
      data: t
    });
  }
},
}
