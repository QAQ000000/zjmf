export default {
  // Baseline module 06c5 in js/PermissionsEdit~31ecd969.b2153a36.js:154:96
  "1:06c5": function (e, t, r) {
  "use strict";

  r.d(t, "a", function () {
    return a;
  });
  r("a630"), r("fb6a"), r("b0c0"), r("d3b7"), r("25f0"), r("3ca3");
  var n = r("6b75");
  function a(e, t) {
    if (e) {
      if ("string" === typeof e) return Object(n["a"])(e, t);
      var r = Object.prototype.toString.call(e).slice(8, -1);
      return "Object" === r && e.constructor && (r = e.constructor.name), "Map" === r || "Set" === r ? Array.from(r) : "Arguments" === r || /^(?:Ui|I)nt(?:8|16|32)(?:Clamped)?Array$/.test(r) ? Object(n["a"])(e, t) : void 0;
    }
  }
},
  // Baseline module 224c in js/PermissionsEdit~31ecd969.b2153a36.js:154:557
  "1:224c": function (e, t, r) {
  "use strict";

  r.d(t, "f", function () {
    return a;
  }), r.d(t, "g", function () {
    return o;
  }), r.d(t, "a", function () {
    return i;
  }), r.d(t, "d", function () {
    return s;
  }), r.d(t, "e", function () {
    return c;
  }), r.d(t, "c", function () {
    return d;
  }), r.d(t, "b", function () {
    return u;
  });
  var n = r("a27e");
  function a() {
    return Object(n["a"])({
      url: "rbac",
      method: "get"
    });
  }
  function o() {
    return Object(n["a"])({
      url: "rbac/role_page",
      method: "get"
    });
  }
  function i(e) {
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
  function c(e) {
    return Object(n["a"])({
      url: "rbac/edit",
      method: "post",
      data: e
    });
  }
  function d(e) {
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
  // Baseline module 2532 in js/PermissionsEdit~31ecd969.b2153a36.js:154:1347
  "1:2532": function (e, t, r) {
  "use strict";

  var n = r("23e7"),
    a = r("5a34"),
    o = r("1d80"),
    i = r("ab13");
  n({
    target: "String",
    proto: !0,
    forced: !i("includes")
  }, {
    includes: function (e) {
      return !!~String(o(this)).indexOf(a(e), arguments.length > 1 ? arguments[1] : void 0);
    }
  });
},
  // Baseline module 2909 in js/PermissionsEdit~31ecd969.b2153a36.js:154:1588
  "1:2909": function (e, t, r) {
  "use strict";

  r.d(t, "a", function () {
    return c;
  });
  var n = r("6b75");
  function a(e) {
    if (Array.isArray(e)) return Object(n["a"])(e);
  }
  r("a4d3"), r("e01a"), r("d28b"), r("a630"), r("e260"), r("d3b7"), r("3ca3"), r("ddb0");
  function o(e) {
    if ("undefined" !== typeof Symbol && Symbol.iterator in Object(e)) return Array.from(e);
  }
  var i = r("06c5");
  function s() {
    throw new TypeError("Invalid attempt to spread non-iterable instance.\nIn order to be iterable, non-array objects must have a [Symbol.iterator]() method.");
  }
  function c(e) {
    return a(e) || o(e) || Object(i["a"])(e) || s();
  }
},
  // Baseline module 4de4 in js/PermissionsEdit~31ecd969.b2153a36.js:154:2152
  "1:4de4": function (e, t, r) {
  "use strict";

  var n = r("23e7"),
    a = r("b727").filter,
    o = r("1dde"),
    i = r("ae40"),
    s = o("filter"),
    c = i("filter");
  n({
    target: "Array",
    proto: !0,
    forced: !s || !c
  }, {
    filter: function (e) {
      return a(this, e, arguments.length > 1 ? arguments[1] : void 0);
    }
  });
},
  // Baseline module 4df4 in js/PermissionsEdit~31ecd969.b2153a36.js:154:2397
  "1:4df4": function (e, t, r) {
  "use strict";

  var n = r("0366"),
    a = r("7b0b"),
    o = r("9bdd"),
    i = r("e95a"),
    s = r("50c4"),
    c = r("8418"),
    d = r("35a1");
  e.exports = function (e) {
    var t,
      r,
      u,
      l,
      f,
      m,
      b = a(e),
      h = "function" == typeof this ? this : Array,
      p = arguments.length,
      g = p > 1 ? arguments[1] : void 0,
      y = void 0 !== g,
      v = d(b),
      _ = 0;
    if (y && (g = n(g, p > 2 ? arguments[2] : void 0, 2)), void 0 == v || h == Array && i(v)) for (t = s(b.length), r = new h(t); t > _; _++) m = y ? g(b[_], _) : b[_], c(r, _, m);else for (l = v.call(b), f = l.next, r = new h(); !(u = f.call(l)).done; _++) m = y ? o(l, g, [u.value, _], !0) : u.value, c(r, _, m);
    return r.length = _, r;
  };
},
  // Baseline module 5a34 in js/PermissionsEdit~31ecd969.b2153a36.js:154:2931
  "1:5a34": function (e, t, r) {
  var n = r("44e7");
  e.exports = function (e) {
    if (n(e)) throw TypeError("The method doesn't accept regular expressions");
    return e;
  };
},
  // Baseline module 6b75 in js/PermissionsEdit~31ecd969.b2153a36.js:154:3076
  "1:6b75": function (e, t, r) {
  "use strict";

  function n(e, t) {
    (null == t || t > e.length) && (t = e.length);
    for (var r = 0, n = new Array(t); r < t; r++) n[r] = e[r];
    return n;
  }
  r.d(t, "a", function () {
    return n;
  });
},
  // Baseline module 7223 in js/PermissionsEdit~31ecd969.b2153a36.js:154:3251
  "1:7223": function (e, t, r) {
  "use strict";

  var n = r("e9a5"),
    a = r.n(n);
  a.a;
},
  // Baseline module 8418 in js/PermissionsEdit~31ecd969.b2153a36.js:154:10905
  "1:8418": function (e, t, r) {
  "use strict";

  var n = r("c04e"),
    a = r("9bf2"),
    o = r("5c6c");
  e.exports = function (e, t, r) {
    var i = n(t);
    i in e ? a.f(e, i, o(0, r)) : e[i] = r;
  };
},
  // Baseline module 99af in js/PermissionsEdit~31ecd969.b2153a36.js:154:11050
  "1:99af": function (e, t, r) {
  "use strict";

  var n = r("23e7"),
    a = r("d039"),
    o = r("e8b5"),
    i = r("861d"),
    s = r("7b0b"),
    c = r("50c4"),
    d = r("8418"),
    u = r("65f0"),
    l = r("1dde"),
    f = r("b622"),
    m = r("2d00"),
    b = f("isConcatSpreadable"),
    h = 9007199254740991,
    p = "Maximum allowed index exceeded",
    g = m >= 51 || !a(function () {
      var e = [];
      return e[b] = !1, e.concat()[0] !== e;
    }),
    y = l("concat"),
    v = function (e) {
      if (!i(e)) return !1;
      var t = e[b];
      return void 0 !== t ? !!t : o(e);
    },
    _ = !g || !y;
  n({
    target: "Array",
    proto: !0,
    forced: _
  }, {
    concat: function (e) {
      var t,
        r,
        n,
        a,
        o,
        i = s(this),
        l = u(i, 0),
        f = 0;
      for (t = -1, n = arguments.length; t < n; t++) if (o = -1 === t ? i : arguments[t], v(o)) {
        if (a = c(o.length), f + a > h) throw TypeError(p);
        for (r = 0; r < a; r++, f++) r in o && d(l, f, o[r]);
      } else {
        if (f >= h) throw TypeError(p);
        d(l, f++, o);
      }
      return l.length = f, l;
    }
  });
},
  // Baseline module a630 in js/PermissionsEdit~31ecd969.b2153a36.js:154:11775
  "1:a630": function (e, t, r) {
  var n = r("23e7"),
    a = r("4df4"),
    o = r("1c7e"),
    i = !o(function (e) {
      Array.from(e);
    });
  n({
    target: "Array",
    stat: !0,
    forced: i
  }, {
    from: a
  });
},
  // Baseline module ab13 in js/PermissionsEdit~31ecd969.b2153a36.js:154:11918
  "1:ab13": function (e, t, r) {
  var n = r("b622"),
    a = n("match");
  e.exports = function (e) {
    var t = /./;
    try {
      "/./"[e](t);
    } catch (r) {
      try {
        return t[a] = !1, "/./"[e](t);
      } catch (n) {}
    }
    return !1;
  };
},
  // Baseline module b85c in js/PermissionsEdit~31ecd969.b2153a36.js:154:12078
  "1:b85c": function (e, t, r) {
  "use strict";

  r.d(t, "a", function () {
    return a;
  });
  r("a4d3"), r("e01a"), r("d28b"), r("e260"), r("d3b7"), r("3ca3"), r("ddb0");
  var n = r("06c5");
  function a(e) {
    if ("undefined" === typeof Symbol || null == e[Symbol.iterator]) {
      if (Array.isArray(e) || (e = Object(n["a"])(e))) {
        var t = 0,
          r = function () {};
        return {
          s: r,
          n: function () {
            return t >= e.length ? {
              done: !0
            } : {
              done: !1,
              value: e[t++]
            };
          },
          e: function (e) {
            throw e;
          },
          f: r
        };
      }
      throw new TypeError("Invalid attempt to iterate non-iterable instance.\nIn order to be iterable, non-array objects must have a [Symbol.iterator]() method.");
    }
    var a,
      o,
      i = !0,
      s = !1;
    return {
      s: function () {
        a = e[Symbol.iterator]();
      },
      n: function () {
        var e = a.next();
        return i = e.done, e;
      },
      e: function (e) {
        s = !0, o = e;
      },
      f: function () {
        try {
          i || null == a["return"] || a["return"]();
        } finally {
          if (s) throw o;
        }
      }
    };
  }
},
  // Baseline module caad in js/PermissionsEdit~31ecd969.b2153a36.js:154:16070
  "1:caad": function (e, t, r) {
  "use strict";

  var n = r("23e7"),
    a = r("4d64").includes,
    o = r("44d2"),
    i = r("ae40"),
    s = i("indexOf", {
      ACCESSORS: !0,
      1: 0
    });
  n({
    target: "Array",
    proto: !0,
    forced: !s
  }, {
    includes: function (e) {
      return a(this, e, arguments.length > 1 ? arguments[1] : void 0);
    }
  }), o("includes");
},
  // Baseline module e9a5 in js/PermissionsEdit~31ecd969.b2153a36.js:154:16333
  "1:e9a5": function (e, t, r) {},
  // Baseline module fb6a in js/PermissionsEdit~31ecd969.b2153a36.js:154:16356
  "1:fb6a": function (e, t, r) {
  "use strict";

  var n = r("23e7"),
    a = r("861d"),
    o = r("e8b5"),
    i = r("23cb"),
    s = r("50c4"),
    c = r("fc6a"),
    d = r("8418"),
    u = r("b622"),
    l = r("1dde"),
    f = r("ae40"),
    m = l("slice"),
    b = f("slice", {
      ACCESSORS: !0,
      0: 0,
      1: 2
    }),
    h = u("species"),
    p = [].slice,
    g = Math.max;
  n({
    target: "Array",
    proto: !0,
    forced: !m || !b
  }, {
    slice: function (e, t) {
      var r,
        n,
        u,
        l = c(this),
        f = s(l.length),
        m = i(e, f),
        b = i(void 0 === t ? f : t, f);
      if (o(l) && (r = l.constructor, "function" != typeof r || r !== Array && !o(r.prototype) ? a(r) && (r = r[h], null === r && (r = void 0)) : r = void 0, r === Array || void 0 === r)) return p.call(l, m, b);
      for (n = new (void 0 === r ? Array : r)(g(b - m, 0)), u = 0; m < b; m++, u++) m in l && d(n, u, l[m]);
      return n.length = u, n;
    }
  });
},
}
