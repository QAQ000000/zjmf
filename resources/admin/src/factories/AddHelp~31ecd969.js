export default {
  // Baseline module 4de4 in js/AddHelp~31ecd969.b63f4356.js:1:88
  "0:4de4": function (e, t, a) {
  "use strict";

  var r = a("23e7"),
    n = a("b727").filter,
    i = a("1dde"),
    s = a("ae40"),
    l = i("filter"),
    o = s("filter");
  r({
    target: "Array",
    proto: !0,
    forced: !l || !o
  }, {
    filter: function (e) {
      return n(this, e, arguments.length > 1 ? arguments[1] : void 0);
    }
  });
},
  // Baseline module 94ca2 in js/AddHelp~31ecd969.b63f4356.js:1:6501
  "0:94ca2": function (e, t, a) {
  "use strict";

  a.d(t, "i", function () {
    return n;
  }), a.d(t, "h", function () {
    return i;
  }), a.d(t, "g", function () {
    return s;
  }), a.d(t, "a", function () {
    return l;
  }), a.d(t, "d", function () {
    return o;
  }), a.d(t, "b", function () {
    return c;
  }), a.d(t, "f", function () {
    return u;
  }), a.d(t, "e", function () {
    return d;
  }), a.d(t, "c", function () {
    return m;
  });
  var r = a("a27e");
  function n(e, t, a, n, i) {
    return Object(r["a"])({
      url: "news/list",
      params: {
        page: e,
        limit: t,
        parent_id: a,
        orderby: n,
        sorting: i
      }
    });
  }
  function i(e) {
    return Object(r["a"])({
      url: "news/catspage",
      params: e
    });
  }
  function s(e) {
    return Object(r["a"])({
      url: "news/catelist",
      params: e
    });
  }
  function l(e) {
    return Object(r["a"])({
      url: "news/editcat",
      method: "post",
      data: e
    });
  }
  function o(e) {
    return Object(r["a"])({
      url: "news/cat",
      method: "delete",
      params: {
        id: e
      }
    });
  }
  function c(e) {
    return Object(r["a"])({
      url: "news/editcontent",
      method: "post",
      data: e
    });
  }
  function u(e) {
    return Object(r["a"])({
      url: "news/content",
      params: {
        id: e
      }
    });
  }
  function d(e) {
    return Object(r["a"])({
      url: "news/content",
      method: "delete",
      params: {
        id: e
      }
    });
  }
  function m(e) {
    return Object(r["a"])({
      url: "news/checkalias",
      method: "get",
      params: e
    });
  }
},
}
