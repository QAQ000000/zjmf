export default {
  // Baseline module 129f in js/NewsCategory~31ecd969.aefed11b.js:1:93
  "0:129f": function (t, e) {
  t.exports = Object.is || function (t, e) {
    return t === e ? 0 !== t || 1 / t === 1 / e : t != t && e != e;
  };
},
  // Baseline module 4de4 in js/NewsCategory~31ecd969.aefed11b.js:1:192
  "0:4de4": function (t, e, a) {
  "use strict";

  var n = a("23e7"),
    i = a("b727").filter,
    r = a("1dde"),
    s = a("ae40"),
    l = r("filter"),
    o = s("filter");
  n({
    target: "Array",
    proto: !0,
    forced: !l || !o
  }, {
    filter: function (t) {
      return i(this, t, arguments.length > 1 ? arguments[1] : void 0);
    }
  });
},
  // Baseline module 841c in js/NewsCategory~31ecd969.aefed11b.js:1:10092
  "0:841c": function (t, e, a) {
  "use strict";

  var n = a("d784"),
    i = a("825a"),
    r = a("1d80"),
    s = a("129f"),
    l = a("14c3");
  n("search", 1, function (t, e, a) {
    return [function (e) {
      var a = r(this),
        n = void 0 == e ? void 0 : e[t];
      return void 0 !== n ? n.call(e, a) : new RegExp(e)[t](String(a));
    }, function (t) {
      var n = a(e, t, this);
      if (n.done) return n.value;
      var r = i(t),
        o = String(this),
        c = r.lastIndex;
      s(c, 0) || (r.lastIndex = 0);
      var u = l(r, o);
      return s(r.lastIndex, c) || (r.lastIndex = c), null === u ? -1 : u.index;
    }];
  });
},
  // Baseline module 94ca2 in js/NewsCategory~31ecd969.aefed11b.js:1:10538
  "0:94ca2": function (t, e, a) {
  "use strict";

  a.d(e, "i", function () {
    return i;
  }), a.d(e, "h", function () {
    return r;
  }), a.d(e, "g", function () {
    return s;
  }), a.d(e, "a", function () {
    return l;
  }), a.d(e, "d", function () {
    return o;
  }), a.d(e, "b", function () {
    return c;
  }), a.d(e, "f", function () {
    return u;
  }), a.d(e, "e", function () {
    return d;
  }), a.d(e, "c", function () {
    return f;
  });
  var n = a("a27e");
  function i(t, e, a, i, r) {
    return Object(n["a"])({
      url: "news/list",
      params: {
        page: t,
        limit: e,
        parent_id: a,
        orderby: i,
        sorting: r
      }
    });
  }
  function r(t) {
    return Object(n["a"])({
      url: "news/catspage",
      params: t
    });
  }
  function s(t) {
    return Object(n["a"])({
      url: "news/catelist",
      params: t
    });
  }
  function l(t) {
    return Object(n["a"])({
      url: "news/editcat",
      method: "post",
      data: t
    });
  }
  function o(t) {
    return Object(n["a"])({
      url: "news/cat",
      method: "delete",
      params: {
        id: t
      }
    });
  }
  function c(t) {
    return Object(n["a"])({
      url: "news/editcontent",
      method: "post",
      data: t
    });
  }
  function u(t) {
    return Object(n["a"])({
      url: "news/content",
      params: {
        id: t
      }
    });
  }
  function d(t) {
    return Object(n["a"])({
      url: "news/content",
      method: "delete",
      params: {
        id: t
      }
    });
  }
  function f(t) {
    return Object(n["a"])({
      url: "news/checkalias",
      method: "get",
      params: t
    });
  }
},
}
