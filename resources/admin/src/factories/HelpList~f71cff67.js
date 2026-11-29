export default {
  // Baseline module 94ca2 in js/HelpList~f71cff67.50f882d7.js:1:4329
  "0:94ca2": function (t, e, n) {
  "use strict";

  n.d(e, "i", function () {
    return r;
  }), n.d(e, "h", function () {
    return i;
  }), n.d(e, "g", function () {
    return l;
  }), n.d(e, "a", function () {
    return s;
  }), n.d(e, "d", function () {
    return o;
  }), n.d(e, "b", function () {
    return c;
  }), n.d(e, "f", function () {
    return u;
  }), n.d(e, "e", function () {
    return d;
  }), n.d(e, "c", function () {
    return g;
  });
  var a = n("a27e");
  function r(t, e, n, r, i) {
    return Object(a["a"])({
      url: "news/list",
      params: {
        page: t,
        limit: e,
        parent_id: n,
        orderby: r,
        sorting: i
      }
    });
  }
  function i(t) {
    return Object(a["a"])({
      url: "news/catspage",
      params: t
    });
  }
  function l(t) {
    return Object(a["a"])({
      url: "news/catelist",
      params: t
    });
  }
  function s(t) {
    return Object(a["a"])({
      url: "news/editcat",
      method: "post",
      data: t
    });
  }
  function o(t) {
    return Object(a["a"])({
      url: "news/cat",
      method: "delete",
      params: {
        id: t
      }
    });
  }
  function c(t) {
    return Object(a["a"])({
      url: "news/editcontent",
      method: "post",
      data: t
    });
  }
  function u(t) {
    return Object(a["a"])({
      url: "news/content",
      params: {
        id: t
      }
    });
  }
  function d(t) {
    return Object(a["a"])({
      url: "news/content",
      method: "delete",
      params: {
        id: t
      }
    });
  }
  function g(t) {
    return Object(a["a"])({
      url: "news/checkalias",
      method: "get",
      params: t
    });
  }
},
}
