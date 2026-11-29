export default {
  // Baseline module 129f in js/HelpCategory~31ecd969.8d29a18a.js:1:93
  "0:129f": function (e, t) {
  e.exports = Object.is || function (e, t) {
    return e === t ? 0 !== e || 1 / e === 1 / t : e != e && t != t;
  };
},
  // Baseline module 4de4 in js/HelpCategory~31ecd969.8d29a18a.js:1:9989
  "0:4de4": function (e, t, a) {
  "use strict";

  var n = a("23e7"),
    r = a("b727").filter,
    i = a("1dde"),
    s = a("ae40"),
    l = i("filter"),
    o = s("filter");
  n({
    target: "Array",
    proto: !0,
    forced: !l || !o
  }, {
    filter: function (e) {
      return r(this, e, arguments.length > 1 ? arguments[1] : void 0);
    }
  });
},
  // Baseline module 841c in js/HelpCategory~31ecd969.8d29a18a.js:1:10234
  "0:841c": function (e, t, a) {
  "use strict";

  var n = a("d784"),
    r = a("825a"),
    i = a("1d80"),
    s = a("129f"),
    l = a("14c3");
  n("search", 1, function (e, t, a) {
    return [function (t) {
      var a = i(this),
        n = void 0 == t ? void 0 : t[e];
      return void 0 !== n ? n.call(t, a) : new RegExp(t)[e](String(a));
    }, function (e) {
      var n = a(t, e, this);
      if (n.done) return n.value;
      var i = r(e),
        o = String(this),
        c = i.lastIndex;
      s(c, 0) || (i.lastIndex = 0);
      var u = l(i, o);
      return s(i.lastIndex, c) || (i.lastIndex = c), null === u ? -1 : u.index;
    }];
  });
},
  // Baseline module 94ca2 in js/HelpCategory~31ecd969.8d29a18a.js:1:10680
  "0:94ca2": function (e, t, a) {
  "use strict";

  a.d(t, "i", function () {
    return r;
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
    return f;
  });
  var n = a("a27e");
  function r(e, t, a, r, i) {
    return Object(n["a"])({
      url: "news/list",
      params: {
        page: e,
        limit: t,
        parent_id: a,
        orderby: r,
        sorting: i
      }
    });
  }
  function i(e) {
    return Object(n["a"])({
      url: "news/catspage",
      params: e
    });
  }
  function s(e) {
    return Object(n["a"])({
      url: "news/catelist",
      params: e
    });
  }
  function l(e) {
    return Object(n["a"])({
      url: "news/editcat",
      method: "post",
      data: e
    });
  }
  function o(e) {
    return Object(n["a"])({
      url: "news/cat",
      method: "delete",
      params: {
        id: e
      }
    });
  }
  function c(e) {
    return Object(n["a"])({
      url: "news/editcontent",
      method: "post",
      data: e
    });
  }
  function u(e) {
    return Object(n["a"])({
      url: "news/content",
      params: {
        id: e
      }
    });
  }
  function d(e) {
    return Object(n["a"])({
      url: "news/content",
      method: "delete",
      params: {
        id: e
      }
    });
  }
  function f(e) {
    return Object(n["a"])({
      url: "news/checkalias",
      method: "get",
      params: e
    });
  }
},
}
