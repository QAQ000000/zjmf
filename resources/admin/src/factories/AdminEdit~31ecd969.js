export default {
  // Baseline module 2532 in js/AdminEdit~31ecd969.ac1f09fd.js:1:88
  "0:2532": function (e, t, a) {
  "use strict";

  var r = a("23e7"),
    n = a("5a34"),
    i = a("1d80"),
    s = a("ab13");
  r({
    target: "String",
    proto: !0,
    forced: !s("includes")
  }, {
    includes: function (e) {
      return !!~String(i(this)).indexOf(n(e), arguments.length > 1 ? arguments[1] : void 0);
    }
  });
},
  // Baseline module 391c in js/AdminEdit~31ecd969.ac1f09fd.js:1:13428
  "0:391c": function (e, t, a) {
  "use strict";

  var r = a("5bf6"),
    n = a.n(r);
  n.a;
},
  // Baseline module 5a34 in js/AdminEdit~31ecd969.ac1f09fd.js:1:13494
  "0:5a34": function (e, t, a) {
  var r = a("44e7");
  e.exports = function (e) {
    if (r(e)) throw TypeError("The method doesn't accept regular expressions");
    return e;
  };
},
  // Baseline module 5bf6 in js/AdminEdit~31ecd969.ac1f09fd.js:1:13639
  "0:5bf6": function (e, t, a) {},
  // Baseline module ab13 in js/AdminEdit~31ecd969.ac1f09fd.js:1:13662
  "0:ab13": function (e, t, a) {
  var r = a("b622"),
    n = r("match");
  e.exports = function (e) {
    var t = /./;
    try {
      "/./"[e](t);
    } catch (a) {
      try {
        return t[n] = !1, "/./"[e](t);
      } catch (r) {}
    }
    return !1;
  };
},
  // Baseline module c9da in js/AdminEdit~31ecd969.ac1f09fd.js:1:17047
  "0:c9da": function (e, t, a) {
  "use strict";

  a.d(t, "e", function () {
    return n;
  }), a.d(t, "c", function () {
    return i;
  }), a.d(t, "h", function () {
    return s;
  }), a.d(t, "a", function () {
    return o;
  }), a.d(t, "d", function () {
    return l;
  }), a.d(t, "b", function () {
    return c;
  }), a.d(t, "f", function () {
    return d;
  }), a.d(t, "g", function () {
    return m;
  });
  var r = a("a27e");
  function n(e, t) {
    return Object(r["a"])({
      url: "adminuser",
      params: {
        page: t,
        limit: e
      }
    });
  }
  function i(e) {
    return Object(r["a"])({
      url: "adminuser/".concat(e, "/"),
      method: "delete"
    });
  }
  function s(e) {
    return Object(r["a"])({
      url: "adminuser/update",
      method: "post",
      data: e
    });
  }
  function o() {
    return Object(r["a"])({
      url: "create_page"
    });
  }
  function l(e) {
    return Object(r["a"])({
      url: "adminuser/".concat(e),
      method: "get"
    });
  }
  function c(e) {
    return Object(r["a"])({
      url: "adminuser",
      method: "post",
      data: e
    });
  }
  function d() {
    return Object(r["a"])({
      url: "user/get_black_list"
    });
  }
  function m(e) {
    return Object(r["a"])({
      url: "user/remove_black_list",
      method: "post",
      data: e
    });
  }
},
  // Baseline module caad in js/AdminEdit~31ecd969.ac1f09fd.js:1:17985
  "0:caad": function (e, t, a) {
  "use strict";

  var r = a("23e7"),
    n = a("4d64").includes,
    i = a("44d2"),
    s = a("ae40"),
    o = s("indexOf", {
      ACCESSORS: !0,
      1: 0
    });
  r({
    target: "Array",
    proto: !0,
    forced: !o
  }, {
    includes: function (e) {
      return n(this, e, arguments.length > 1 ? arguments[1] : void 0);
    }
  }), i("includes");
},
}
