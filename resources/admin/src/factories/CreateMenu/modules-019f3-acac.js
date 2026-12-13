  // Baseline module 019f3 in js/CreateMenu~31ecd969.1b6be465.js:1:92
  "0:019f3": function (e, t, a) {
  "use strict";

  a.d(t, "a", function () {
    return r;
  });
  a("4160"), a("b64b"), a("d3b7"), a("3ca3"), a("10d1"), a("159b"), a("ddb0");
  var n = a("53ca");
  function r(e) {
    var t = arguments.length > 1 && void 0 !== arguments[1] ? arguments[1] : new WeakMap();
    if (null === e || "object" !== Object(n["a"])(e)) return e;
    if (t.get(e)) return e;
    var a = Array.isArray(e) ? [] : {};
    return t.set(e, a), Object.keys(e).forEach(function (n) {
      a[n] = r(e[n], t);
    }), a;
  }
},
  // Baseline module 06c5 in js/CreateMenu~31ecd969.1b6be465.js:1:512
  "0:06c5": function (e, t, a) {
  "use strict";

  a.d(t, "a", function () {
    return r;
  });
  a("a630"), a("fb6a"), a("b0c0"), a("d3b7"), a("25f0"), a("3ca3");
  var n = a("6b75");
  function r(e, t) {
    if (e) {
      if ("string" === typeof e) return Object(n["a"])(e, t);
      var a = Object.prototype.toString.call(e).slice(8, -1);
      return "Object" === a && e.constructor && (a = e.constructor.name), "Map" === a || "Set" === a ? Array.from(a) : "Arguments" === a || /^(?:Ui|I)nt(?:8|16|32)(?:Clamped)?Array$/.test(a) ? Object(n["a"])(e, t) : void 0;
    }
  }
},
  // Baseline module 10d1 in js/CreateMenu~31ecd969.1b6be465.js:1:973
  "0:10d1": function (e, t, a) {
  "use strict";

  var n,
    r = a("da84"),
    s = a("e2cc"),
    i = a("f183"),
    l = a("6d61"),
    o = a("acac"),
    d = a("861d"),
    c = a("69f3").enforce,
    b = a("7f9a"),
    u = !r.ActiveXObject && "ActiveXObject" in r,
    x = Object.isExtensible,
    p = function (e) {
      return function () {
        return e(this, arguments.length ? arguments[0] : void 0);
      };
    },
    f = e.exports = l("WeakMap", p, o);
  if (b && u) {
    n = o.getConstructor(p, "WeakMap", !0), i.REQUIRED = !0;
    var g = f.prototype,
      m = g["delete"],
      h = g.has,
      v = g.get,
      y = g.set;
    s(g, {
      delete: function (e) {
        if (d(e) && !x(e)) {
          var t = c(this);
          return t.frozen || (t.frozen = new n()), m.call(this, e) || t.frozen["delete"](e);
        }
        return m.call(this, e);
      },
      has: function (e) {
        if (d(e) && !x(e)) {
          var t = c(this);
          return t.frozen || (t.frozen = new n()), h.call(this, e) || t.frozen.has(e);
        }
        return h.call(this, e);
      },
      get: function (e) {
        if (d(e) && !x(e)) {
          var t = c(this);
          return t.frozen || (t.frozen = new n()), h.call(this, e) ? v.call(this, e) : t.frozen.get(e);
        }
        return v.call(this, e);
      },
      set: function (e, t) {
        if (d(e) && !x(e)) {
          var a = c(this);
          a.frozen || (a.frozen = new n()), h.call(this, e) ? y.call(this, e, t) : a.frozen.set(e, t);
        } else y.call(this, e, t);
        return this;
      }
    });
  }
},
  // Baseline module 2133 in js/CreateMenu~31ecd969.1b6be465.js:1:2005
  "0:2133": function (e, t, a) {
  "use strict";

  var n = a("e95e"),
    r = a.n(n);
  r.a;
},
  // Baseline module 2532 in js/CreateMenu~31ecd969.1b6be465.js:1:2069
  "0:2532": function (e, t, a) {
  "use strict";

  var n = a("23e7"),
    r = a("5a34"),
    s = a("1d80"),
    i = a("ab13");
  n({
    target: "String",
    proto: !0,
    forced: !i("includes")
  }, {
    includes: function (e) {
      return !!~String(s(this)).indexOf(r(e), arguments.length > 1 ? arguments[1] : void 0);
    }
  });
},
  // Baseline module 2909 in js/CreateMenu~31ecd969.1b6be465.js:1:2310
  "0:2909": function (e, t, a) {
  "use strict";

  a.d(t, "a", function () {
    return o;
  });
  var n = a("6b75");
  function r(e) {
    if (Array.isArray(e)) return Object(n["a"])(e);
  }
  a("a4d3"), a("e01a"), a("d28b"), a("a630"), a("e260"), a("d3b7"), a("3ca3"), a("ddb0");
  function s(e) {
    if ("undefined" !== typeof Symbol && Symbol.iterator in Object(e)) return Array.from(e);
  }
  var i = a("06c5");
  function l() {
    throw new TypeError("Invalid attempt to spread non-iterable instance.\nIn order to be iterable, non-array objects must have a [Symbol.iterator]() method.");
  }
  function o(e) {
    return r(e) || s(e) || Object(i["a"])(e) || l();
  }
},
  // Baseline module 4df4 in js/CreateMenu~31ecd969.1b6be465.js:1:2874
  "0:4df4": function (e, t, a) {
  "use strict";

  var n = a("0366"),
    r = a("7b0b"),
    s = a("9bdd"),
    i = a("e95a"),
    l = a("50c4"),
    o = a("8418"),
    d = a("35a1");
  e.exports = function (e) {
    var t,
      a,
      c,
      b,
      u,
      x,
      p = r(e),
      f = "function" == typeof this ? this : Array,
      g = arguments.length,
      m = g > 1 ? arguments[1] : void 0,
      h = void 0 !== m,
      v = d(p),
      y = 0;
    if (h && (m = n(m, g > 2 ? arguments[2] : void 0, 2)), void 0 == v || f == Array && i(v)) for (t = l(p.length), a = new f(t); t > y; y++) x = h ? m(p[y], y) : p[y], o(a, y, x);else for (b = v.call(p), u = b.next, a = new f(); !(c = u.call(b)).done; y++) x = h ? s(b, m, [c.value, y], !0) : c.value, o(a, y, x);
    return a.length = y, a;
  };
},
  // Baseline module 5191 in js/CreateMenu~31ecd969.1b6be465.js:1:3406
  "0:5191": function (e, t, a) {},
  // Baseline module 5a34 in js/CreateMenu~31ecd969.1b6be465.js:1:3431
  "0:5a34": function (e, t, a) {
  var n = a("44e7");
  e.exports = function (e) {
    if (n(e)) throw TypeError("The method doesn't accept regular expressions");
    return e;
  };
},
  // Baseline module 6b75 in js/CreateMenu~31ecd969.1b6be465.js:1:3576
  "0:6b75": function (e, t, a) {
  "use strict";

  function n(e, t) {
    (null == t || t > e.length) && (t = e.length);
    for (var a = 0, n = new Array(t); a < t; a++) n[a] = e[a];
    return n;
  }
  a.d(t, "a", function () {
    return n;
  });
},
  // Baseline module 7db8 in js/CreateMenu~31ecd969.1b6be465.js:1:3753
  "0:7db8": function (e, t, a) {
  "use strict";

  var n = a("f805"),
    r = a.n(n);
  r.a;
},
  // Baseline module a17f in js/CreateMenu~31ecd969.1b6be465.js:1:39402
  "0:a17f": function (e, t, a) {
  "use strict";

  var n = a("5191"),
    r = a.n(n);
  r.a;
},
  // Baseline module a434 in js/CreateMenu~31ecd969.1b6be465.js:1:39466
  "0:a434": function (e, t, a) {
  "use strict";

  var n = a("23e7"),
    r = a("23cb"),
    s = a("a691"),
    i = a("50c4"),
    l = a("7b0b"),
    o = a("65f0"),
    d = a("8418"),
    c = a("1dde"),
    b = a("ae40"),
    u = c("splice"),
    x = b("splice", {
      ACCESSORS: !0,
      0: 0,
      1: 2
    }),
    p = Math.max,
    f = Math.min,
    g = 9007199254740991,
    m = "Maximum allowed length exceeded";
  n({
    target: "Array",
    proto: !0,
    forced: !u || !x
  }, {
    splice: function (e, t) {
      var a,
        n,
        c,
        b,
        u,
        x,
        h = l(this),
        v = i(h.length),
        y = r(e, v),
        _ = arguments.length;
      if (0 === _ ? a = n = 0 : 1 === _ ? (a = 0, n = v - y) : (a = _ - 2, n = f(p(s(t), 0), v - y)), v + a - n > g) throw TypeError(m);
      for (c = o(h, n), b = 0; b < n; b++) u = y + b, u in h && d(c, b, h[u]);
      if (c.length = n, a < n) {
        for (b = y; b < v - n; b++) u = b + n, x = b + a, u in h ? h[x] = h[u] : delete h[x];
        for (b = v; b > v - n + a; b--) delete h[b - 1];
      } else if (a > n) for (b = v - n; b > y; b--) u = b + n - 1, x = b + a - 1, u in h ? h[x] = h[u] : delete h[x];
      for (b = 0; b < a; b++) h[b + y] = arguments[b + 2];
      return h.length = v - n + a, c;
    }
  });
},
  // Baseline module a630 in js/CreateMenu~31ecd969.1b6be465.js:1:40263
  "0:a630": function (e, t, a) {
  var n = a("23e7"),
    r = a("4df4"),
    s = a("1c7e"),
    i = !s(function (e) {
      Array.from(e);
    });
  n({
    target: "Array",
    stat: !0,
    forced: i
  }, {
    from: r
  });
},
  // Baseline module ab13 in js/CreateMenu~31ecd969.1b6be465.js:1:40406
  "0:ab13": function (e, t, a) {
  var n = a("b622"),
    r = n("match");
  e.exports = function (e) {
    var t = /./;
    try {
      "/./"[e](t);
    } catch (a) {
      try {
        return t[r] = !1, "/./"[e](t);
      } catch (n) {}
    }
    return !1;
  };
},
  // Baseline module acac in js/CreateMenu~31ecd969.1b6be465.js:1:40566
  "0:acac": function (e, t, a) {
  "use strict";

  var n = a("e2cc"),
    r = a("f183").getWeakData,
    s = a("825a"),
    i = a("861d"),
    l = a("19aa"),
    o = a("2266"),
    d = a("b727"),
    c = a("5135"),
    b = a("69f3"),
    u = b.set,
    x = b.getterFor,
    p = d.find,
    f = d.findIndex,
    g = 0,
    m = function (e) {
      return e.frozen || (e.frozen = new h());
    },
    h = function () {
      this.entries = [];
    },
    v = function (e, t) {
      return p(e.entries, function (e) {
        return e[0] === t;
      });
    };
  h.prototype = {
    get: function (e) {
      var t = v(this, e);
      if (t) return t[1];
    },
    has: function (e) {
      return !!v(this, e);
    },
    set: function (e, t) {
      var a = v(this, e);
      a ? a[1] = t : this.entries.push([e, t]);
    },
    delete: function (e) {
      var t = f(this.entries, function (t) {
        return t[0] === e;
      });
      return ~t && this.entries.splice(t, 1), !!~t;
    }
  }, e.exports = {
    getConstructor: function (e, t, a, d) {
      var b = e(function (e, n) {
          l(e, b, t), u(e, {
            type: t,
            id: g++,
            frozen: void 0
          }), void 0 != n && o(n, e[d], e, a);
        }),
        p = x(t),
        f = function (e, t, a) {
          var n = p(e),
            i = r(s(t), !0);
          return !0 === i ? m(n).set(t, a) : i[n.id] = a, e;
        };
      return n(b.prototype, {
        delete: function (e) {
          var t = p(this);
          if (!i(e)) return !1;
          var a = r(e);
          return !0 === a ? m(t)["delete"](e) : a && c(a, t.id) && delete a[t.id];
        },
        has: function (e) {
          var t = p(this);
          if (!i(e)) return !1;
          var a = r(e);
          return !0 === a ? m(t).has(e) : a && c(a, t.id);
        }
      }), n(b.prototype, a ? {
        get: function (e) {
          var t = p(this);
          if (i(e)) {
            var a = r(e);
            return !0 === a ? m(t).get(e) : a ? a[t.id] : void 0;
          }
        },
        set: function (e, t) {
          return f(this, e, t);
        }
      } : {
        add: function (e) {
          return f(this, e, !0);
        }
      }), b;
    }
  };
},
