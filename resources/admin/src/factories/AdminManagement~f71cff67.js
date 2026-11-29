export default {
  // Baseline module c9da in js/AdminManagement~f71cff67.b55158ee.js:1:5713
  "0:c9da": function (e, t, n) {
  "use strict";

  n.d(t, "e", function () {
    return r;
  }), n.d(t, "c", function () {
    return i;
  }), n.d(t, "h", function () {
    return s;
  }), n.d(t, "a", function () {
    return l;
  }), n.d(t, "d", function () {
    return c;
  }), n.d(t, "b", function () {
    return o;
  }), n.d(t, "f", function () {
    return u;
  }), n.d(t, "g", function () {
    return d;
  });
  var a = n("a27e");
  function r(e, t) {
    return Object(a["a"])({
      url: "adminuser",
      params: {
        page: t,
        limit: e
      }
    });
  }
  function i(e) {
    return Object(a["a"])({
      url: "adminuser/".concat(e, "/"),
      method: "delete"
    });
  }
  function s(e) {
    return Object(a["a"])({
      url: "adminuser/update",
      method: "post",
      data: e
    });
  }
  function l() {
    return Object(a["a"])({
      url: "create_page"
    });
  }
  function c(e) {
    return Object(a["a"])({
      url: "adminuser/".concat(e),
      method: "get"
    });
  }
  function o(e) {
    return Object(a["a"])({
      url: "adminuser",
      method: "post",
      data: e
    });
  }
  function u() {
    return Object(a["a"])({
      url: "user/get_black_list"
    });
  }
  function d(e) {
    return Object(a["a"])({
      url: "user/remove_black_list",
      method: "post",
      data: e
    });
  }
},
}
