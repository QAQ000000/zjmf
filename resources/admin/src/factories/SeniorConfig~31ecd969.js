export default {
  // Baseline module 019f3 in js/SeniorConfig~31ecd969.48fb543e.js:1:94
  "0:019f3": function (t, e, n) {
  "use strict";

  n.d(e, "a", function () {
    return a;
  });
  n("4160"), n("b64b"), n("d3b7"), n("3ca3"), n("10d1"), n("159b"), n("ddb0");
  var i = n("53ca");
  function a(t) {
    var e = arguments.length > 1 && void 0 !== arguments[1] ? arguments[1] : new WeakMap();
    if (null === t || "object" !== Object(i["a"])(t)) return t;
    if (e.get(t)) return t;
    var n = Array.isArray(t) ? [] : {};
    return e.set(t, n), Object.keys(t).forEach(function (i) {
      n[i] = a(t[i], e);
    }), n;
  }
},
  // Baseline module 10d1 in js/SeniorConfig~31ecd969.48fb543e.js:1:514
  "0:10d1": function (t, e, n) {
  "use strict";

  var i,
    a = n("da84"),
    s = n("e2cc"),
    r = n("f183"),
    o = n("6d61"),
    u = n("acac"),
    l = n("861d"),
    c = n("69f3").enforce,
    d = n("7f9a"),
    m = !a.ActiveXObject && "ActiveXObject" in a,
    p = Object.isExtensible,
    f = function (t) {
      return function () {
        return t(this, arguments.length ? arguments[0] : void 0);
      };
    },
    _ = t.exports = o("WeakMap", f, u);
  if (d && m) {
    i = u.getConstructor(f, "WeakMap", !0), r.REQUIRED = !0;
    var b = _.prototype,
      g = b["delete"],
      h = b.has,
      v = b.get,
      y = b.set;
    s(b, {
      delete: function (t) {
        if (l(t) && !p(t)) {
          var e = c(this);
          return e.frozen || (e.frozen = new i()), g.call(this, t) || e.frozen["delete"](t);
        }
        return g.call(this, t);
      },
      has: function (t) {
        if (l(t) && !p(t)) {
          var e = c(this);
          return e.frozen || (e.frozen = new i()), h.call(this, t) || e.frozen.has(t);
        }
        return h.call(this, t);
      },
      get: function (t) {
        if (l(t) && !p(t)) {
          var e = c(this);
          return e.frozen || (e.frozen = new i()), h.call(this, t) ? v.call(this, t) : e.frozen.get(t);
        }
        return v.call(this, t);
      },
      set: function (t, e) {
        if (l(t) && !p(t)) {
          var n = c(this);
          n.frozen || (n.frozen = new i()), h.call(this, t) ? y.call(this, t, e) : n.frozen.set(t, e);
        } else y.call(this, t, e);
        return this;
      }
    });
  }
},
  // Baseline module 2532 in js/SeniorConfig~31ecd969.48fb543e.js:1:1546
  "0:2532": function (t, e, n) {
  "use strict";

  var i = n("23e7"),
    a = n("5a34"),
    s = n("1d80"),
    r = n("ab13");
  i({
    target: "String",
    proto: !0,
    forced: !r("includes")
  }, {
    includes: function (t) {
      return !!~String(s(this)).indexOf(a(t), arguments.length > 1 ? arguments[1] : void 0);
    }
  });
},
  // Baseline module 45fc in js/SeniorConfig~31ecd969.48fb543e.js:1:1789
  "0:45fc": function (t, e, n) {
  "use strict";

  var i = n("23e7"),
    a = n("b727").some,
    s = n("a640"),
    r = n("ae40"),
    o = s("some"),
    u = r("some");
  i({
    target: "Array",
    proto: !0,
    forced: !o || !u
  }, {
    some: function (t) {
      return a(this, t, arguments.length > 1 ? arguments[1] : void 0);
    }
  });
},
  // Baseline module 4de4 in js/SeniorConfig~31ecd969.48fb543e.js:1:2026
  "0:4de4": function (t, e, n) {
  "use strict";

  var i = n("23e7"),
    a = n("b727").filter,
    s = n("1dde"),
    r = n("ae40"),
    o = s("filter"),
    u = r("filter");
  i({
    target: "Array",
    proto: !0,
    forced: !o || !u
  }, {
    filter: function (t) {
      return a(this, t, arguments.length > 1 ? arguments[1] : void 0);
    }
  });
},
  // Baseline module 5a34 in js/SeniorConfig~31ecd969.48fb543e.js:1:2271
  "0:5a34": function (t, e, n) {
  var i = n("44e7");
  t.exports = function (t) {
    if (i(t)) throw TypeError("The method doesn't accept regular expressions");
    return t;
  };
},
  // Baseline module 6f01 in js/SeniorConfig~31ecd969.48fb543e.js:1:2416
  "0:6f01": function (t, e, n) {},
  // Baseline module 7ce4 in js/SeniorConfig~31ecd969.48fb543e.js:1:2441
  "0:7ce4": function (t, e, n) {
  "use strict";

  var i = n("6f01"),
    a = n.n(i);
  a.a;
},
  // Baseline module 8418 in js/SeniorConfig~31ecd969.48fb543e.js:1:2505
  "0:8418": function (t, e, n) {
  "use strict";

  var i = n("c04e"),
    a = n("9bf2"),
    s = n("5c6c");
  t.exports = function (t, e, n) {
    var r = i(e);
    r in t ? a.f(t, r, s(0, n)) : t[r] = n;
  };
},
  // Baseline module 9911 in js/SeniorConfig~31ecd969.48fb543e.js:1:2648
  "0:9911": function (t, e, n) {
  "use strict";

  var i = n("23e7"),
    a = n("857a"),
    s = n("af03");
  i({
    target: "String",
    proto: !0,
    forced: s("link")
  }, {
    link: function (t) {
      return a(this, "a", "href", t);
    }
  });
},
  // Baseline module a434 in js/SeniorConfig~31ecd969.48fb543e.js:1:2818
  "0:a434": function (t, e, n) {
  "use strict";

  var i = n("23e7"),
    a = n("23cb"),
    s = n("a691"),
    r = n("50c4"),
    o = n("7b0b"),
    u = n("65f0"),
    l = n("8418"),
    c = n("1dde"),
    d = n("ae40"),
    m = c("splice"),
    p = d("splice", {
      ACCESSORS: !0,
      0: 0,
      1: 2
    }),
    f = Math.max,
    _ = Math.min,
    b = 9007199254740991,
    g = "Maximum allowed length exceeded";
  i({
    target: "Array",
    proto: !0,
    forced: !m || !p
  }, {
    splice: function (t, e) {
      var n,
        i,
        c,
        d,
        m,
        p,
        h = o(this),
        v = r(h.length),
        y = a(t, v),
        x = arguments.length;
      if (0 === x ? n = i = 0 : 1 === x ? (n = 0, i = v - y) : (n = x - 2, i = _(f(s(e), 0), v - y)), v + n - i > b) throw TypeError(g);
      for (c = u(h, i), d = 0; d < i; d++) m = y + d, m in h && l(c, d, h[m]);
      if (c.length = i, n < i) {
        for (d = y; d < v - i; d++) m = d + i, p = d + n, m in h ? h[p] = h[m] : delete h[p];
        for (d = v; d > v - i + n; d--) delete h[d - 1];
      } else if (n > i) for (d = v - i; d > y; d--) m = d + i - 1, p = d + n - 1, m in h ? h[p] = h[m] : delete h[p];
      for (d = 0; d < n; d++) h[d + y] = arguments[d + 2];
      return h.length = v - i + n, c;
    }
  });
},
  // Baseline module ab13 in js/SeniorConfig~31ecd969.48fb543e.js:1:3615
  "0:ab13": function (t, e, n) {
  var i = n("b622"),
    a = i("match");
  t.exports = function (t) {
    var e = /./;
    try {
      "/./"[t](e);
    } catch (n) {
      try {
        return e[a] = !1, "/./"[t](e);
      } catch (i) {}
    }
    return !1;
  };
},
  // Baseline module acac in js/SeniorConfig~31ecd969.48fb543e.js:1:3775
  "0:acac": function (t, e, n) {
  "use strict";

  var i = n("e2cc"),
    a = n("f183").getWeakData,
    s = n("825a"),
    r = n("861d"),
    o = n("19aa"),
    u = n("2266"),
    l = n("b727"),
    c = n("5135"),
    d = n("69f3"),
    m = d.set,
    p = d.getterFor,
    f = l.find,
    _ = l.findIndex,
    b = 0,
    g = function (t) {
      return t.frozen || (t.frozen = new h());
    },
    h = function () {
      this.entries = [];
    },
    v = function (t, e) {
      return f(t.entries, function (t) {
        return t[0] === e;
      });
    };
  h.prototype = {
    get: function (t) {
      var e = v(this, t);
      if (e) return e[1];
    },
    has: function (t) {
      return !!v(this, t);
    },
    set: function (t, e) {
      var n = v(this, t);
      n ? n[1] = e : this.entries.push([t, e]);
    },
    delete: function (t) {
      var e = _(this.entries, function (e) {
        return e[0] === t;
      });
      return ~e && this.entries.splice(e, 1), !!~e;
    }
  }, t.exports = {
    getConstructor: function (t, e, n, l) {
      var d = t(function (t, i) {
          o(t, d, e), m(t, {
            type: e,
            id: b++,
            frozen: void 0
          }), void 0 != i && u(i, t[l], t, n);
        }),
        f = p(e),
        _ = function (t, e, n) {
          var i = f(t),
            r = a(s(e), !0);
          return !0 === r ? g(i).set(e, n) : r[i.id] = n, t;
        };
      return i(d.prototype, {
        delete: function (t) {
          var e = f(this);
          if (!r(t)) return !1;
          var n = a(t);
          return !0 === n ? g(e)["delete"](t) : n && c(n, e.id) && delete n[e.id];
        },
        has: function (t) {
          var e = f(this);
          if (!r(t)) return !1;
          var n = a(t);
          return !0 === n ? g(e).has(t) : n && c(n, e.id);
        }
      }), i(d.prototype, n ? {
        get: function (t) {
          var e = f(this);
          if (r(t)) {
            var n = a(t);
            return !0 === n ? g(e).get(t) : n ? n[e.id] : void 0;
          }
        },
        set: function (t, e) {
          return _(this, t, e);
        }
      } : {
        add: function (t) {
          return _(this, t, !0);
        }
      }), d;
    }
  };
},
  // Baseline module b64b in js/SeniorConfig~31ecd969.48fb543e.js:1:30412
  "0:b64b": function (t, e, n) {
  var i = n("23e7"),
    a = n("7b0b"),
    s = n("df75"),
    r = n("d039"),
    o = r(function () {
      s(1);
    });
  i({
    target: "Object",
    stat: !0,
    forced: o
  }, {
    keys: function (t) {
      return s(a(t));
    }
  });
},
  // Baseline module caad in js/SeniorConfig~31ecd969.48fb543e.js:1:30583
  "0:caad": function (t, e, n) {
  "use strict";

  var i = n("23e7"),
    a = n("4d64").includes,
    s = n("44d2"),
    r = n("ae40"),
    o = r("indexOf", {
      ACCESSORS: !0,
      1: 0
    });
  i({
    target: "Array",
    proto: !0,
    forced: !o
  }, {
    includes: function (t) {
      return a(this, t, arguments.length > 1 ? arguments[1] : void 0);
    }
  }), s("includes");
},
  // Baseline module f421 in js/SeniorConfig~31ecd969.48fb543e.js:1:30846
  "0:f421": function (t, e, n) {
  "use strict";

  n.d(e, "x", function () {
    return a;
  }), n.d(e, "w", function () {
    return s;
  }), n.d(e, "p", function () {
    return r;
  }), n.d(e, "l", function () {
    return o;
  }), n.d(e, "m", function () {
    return u;
  }), n.d(e, "s", function () {
    return l;
  }), n.d(e, "c", function () {
    return c;
  }), n.d(e, "t", function () {
    return d;
  }), n.d(e, "q", function () {
    return m;
  }), n.d(e, "h", function () {
    return p;
  }), n.d(e, "a", function () {
    return f;
  }), n.d(e, "k", function () {
    return _;
  }), n.d(e, "u", function () {
    return b;
  }), n.d(e, "F", function () {
    return g;
  }), n.d(e, "E", function () {
    return h;
  }), n.d(e, "z", function () {
    return v;
  }), n.d(e, "C", function () {
    return y;
  }), n.d(e, "y", function () {
    return x;
  }), n.d(e, "v", function () {
    return k;
  }), n.d(e, "A", function () {
    return w;
  }), n.d(e, "D", function () {
    return $;
  }), n.d(e, "o", function () {
    return D;
  }), n.d(e, "B", function () {
    return q;
  }), n.d(e, "i", function () {
    return I;
  }), n.d(e, "e", function () {
    return O;
  }), n.d(e, "d", function () {
    return S;
  }), n.d(e, "b", function () {
    return j;
  }), n.d(e, "j", function () {
    return C;
  }), n.d(e, "n", function () {
    return z;
  }), n.d(e, "r", function () {
    return R;
  }), n.d(e, "f", function () {
    return E;
  }), n.d(e, "g", function () {
    return L;
  });
  var i = n("a27e");
  function a(t) {
    return Object(i["a"])({
      url: "product_list_page",
      params: t
    });
  }
  function s(t) {
    return Object(i["a"])({
      url: "edit_product_group_page",
      params: {
        id: t
      }
    });
  }
  function r(t) {
    return Object(i["a"])({
      url: "save_product_group",
      method: "post",
      data: t
    });
  }
  function o(t) {
    return Object(i["a"])({
      url: "del_product_group",
      method: "delete",
      data: {
        id: t
      }
    });
  }
  function u(t) {
    return Object(i["a"])({
      url: "del_product",
      method: "delete",
      data: {
        id: t
      }
    });
  }
  function l(t) {
    return Object(i["a"])({
      url: "add_product_page",
      params: t
    });
  }
  function c(t) {
    return Object(i["a"])({
      url: "create_product",
      method: "post",
      data: t
    });
  }
  function d(t) {
    return Object(i["a"])({
      url: "edit_product_page/".concat(t)
    });
  }
  function m(t) {
    return Object(i["a"])({
      url: "edit_product",
      method: "post",
      data: t
    });
  }
  function p(t) {
    return Object(i["a"])({
      url: "product_duplicate",
      method: "post",
      data: t
    });
  }
  function f(t) {
    return Object(i["a"])({
      url: "product_downloadcats",
      method: "post",
      data: t
    });
  }
  function _(t) {
    return Object(i["a"])({
      url: "product_del_custom",
      method: "post",
      data: t
    });
  }
  function b(t) {
    return Object(i["a"])({
      url: "provision/".concat(t)
    });
  }
  function g(t) {
    return Object(i["a"])({
      url: "update_productsort",
      method: "post",
      data: t
    });
  }
  function h(t) {
    return Object(i["a"])({
      url: "update_groupsort",
      method: "post",
      data: t
    });
  }
  function v(t) {
    return Object(i["a"])({
      url: "get_upstream_products",
      params: t
    });
  }
  function y(t) {
    return Object(i["a"])({
      url: "product/sync_product_info",
      method: "post",
      data: t
    });
  }
  function x(t) {
    return Object(i["a"])({
      url: "product/get_upstream_price",
      params: t
    });
  }
  function k(t) {
    return Object(i["a"])({
      url: "product_selectcates",
      params: {
        productid: t
      }
    });
  }
  function w(t) {
    return Object(i["a"])({
      url: "product_manage_downloads",
      method: "post",
      data: t
    });
  }
  function $(t) {
    return Object(i["a"])({
      url: "update_firstgroupsort",
      method: "post",
      data: t
    });
  }
  function D(t) {
    return Object(i["a"])({
      url: "edit_product_first_group_page",
      params: t
    });
  }
  function q(t) {
    return Object(i["a"])({
      url: "save_product_first_group",
      method: "post",
      data: t
    });
  }
  function I(t) {
    return Object(i["a"])({
      url: "del_product_first_group",
      method: "delete",
      data: t
    });
  }
  function O(t) {
    return Object(i["a"])({
      url: "advanced_options/page",
      params: t
    });
  }
  function S(t) {
    return Object(i["a"])({
      url: "advanced_options/create",
      method: "post",
      data: t
    });
  }
  function j(t) {
    return Object(i["a"])({
      url: "advanced_options/addcondition",
      method: "post",
      data: t
    });
  }
  function C(t) {
    return Object(i["a"])({
      url: "advanced_options/deletecondition",
      method: "delete",
      params: t
    });
  }
  function z(t) {
    return Object(i["a"])({
      url: "advanced_options/deleteresult",
      method: "delete",
      params: t
    });
  }
  function R(t) {
    return Object(i["a"])({
      url: "edit_stock",
      method: "post",
      data: t
    });
  }
  function E() {
    return Object(i["a"])({
      url: "options/config_options_check_os"
    });
  }
  function L(t) {
    return Object(i["a"])({
      url: "options/config_options_check_os/".concat(t),
      method: "post"
    });
  }
},
}
