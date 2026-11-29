export default {
  // Baseline module 019f3 in js/MenuManage~31ecd969.de60f2fe.js:1:92
  "0:019f3": function (e, t, n) {
  "use strict";

  n.d(t, "a", function () {
    return r;
  });
  n("4160"), n("b64b"), n("d3b7"), n("3ca3"), n("10d1"), n("159b"), n("ddb0");
  var a = n("53ca");
  function r(e) {
    var t = arguments.length > 1 && void 0 !== arguments[1] ? arguments[1] : new WeakMap();
    if (null === e || "object" !== Object(a["a"])(e)) return e;
    if (t.get(e)) return e;
    var n = Array.isArray(e) ? [] : {};
    return t.set(e, n), Object.keys(e).forEach(function (a) {
      n[a] = r(e[a], t);
    }), n;
  }
},
  // Baseline module 10d1 in js/MenuManage~31ecd969.de60f2fe.js:1:512
  "0:10d1": function (e, t, n) {
  "use strict";

  var a,
    r = n("da84"),
    i = n("e2cc"),
    l = n("f183"),
    s = n("6d61"),
    o = n("acac"),
    u = n("861d"),
    c = n("69f3").enforce,
    d = n("7f9a"),
    m = !r.ActiveXObject && "ActiveXObject" in r,
    g = Object.isExtensible,
    f = function (e) {
      return function () {
        return e(this, arguments.length ? arguments[0] : void 0);
      };
    },
    p = e.exports = s("WeakMap", f, o);
  if (d && m) {
    a = o.getConstructor(f, "WeakMap", !0), l.REQUIRED = !0;
    var h = p.prototype,
      b = h["delete"],
      _ = h.has,
      v = h.get,
      k = h.set;
    i(h, {
      delete: function (e) {
        if (u(e) && !g(e)) {
          var t = c(this);
          return t.frozen || (t.frozen = new a()), b.call(this, e) || t.frozen["delete"](e);
        }
        return b.call(this, e);
      },
      has: function (e) {
        if (u(e) && !g(e)) {
          var t = c(this);
          return t.frozen || (t.frozen = new a()), _.call(this, e) || t.frozen.has(e);
        }
        return _.call(this, e);
      },
      get: function (e) {
        if (u(e) && !g(e)) {
          var t = c(this);
          return t.frozen || (t.frozen = new a()), _.call(this, e) ? v.call(this, e) : t.frozen.get(e);
        }
        return v.call(this, e);
      },
      set: function (e, t) {
        if (u(e) && !g(e)) {
          var n = c(this);
          n.frozen || (n.frozen = new a()), _.call(this, e) ? k.call(this, e, t) : n.frozen.set(e, t);
        } else k.call(this, e, t);
        return this;
      }
    });
  }
},
  // Baseline module 33f6 in js/MenuManage~31ecd969.de60f2fe.js:1:1546
  "0:33f6": function (e, t, n) {
  "use strict";

  var a = n("c76e"),
    r = n.n(a);
  r.a;
},
  // Baseline module 4b7a in js/MenuManage~31ecd969.de60f2fe.js:1:1612
  "0:4b7a": function (e, t, n) {},
  // Baseline module 9e5b in js/MenuManage~31ecd969.de60f2fe.js:1:19660
  "0:9e5b": function (e, t, n) {
  "use strict";

  var a = n("4b7a"),
    r = n.n(a);
  r.a;
},
  // Baseline module acac in js/MenuManage~31ecd969.de60f2fe.js:1:19724
  "0:acac": function (e, t, n) {
  "use strict";

  var a = n("e2cc"),
    r = n("f183").getWeakData,
    i = n("825a"),
    l = n("861d"),
    s = n("19aa"),
    o = n("2266"),
    u = n("b727"),
    c = n("5135"),
    d = n("69f3"),
    m = d.set,
    g = d.getterFor,
    f = u.find,
    p = u.findIndex,
    h = 0,
    b = function (e) {
      return e.frozen || (e.frozen = new _());
    },
    _ = function () {
      this.entries = [];
    },
    v = function (e, t) {
      return f(e.entries, function (e) {
        return e[0] === t;
      });
    };
  _.prototype = {
    get: function (e) {
      var t = v(this, e);
      if (t) return t[1];
    },
    has: function (e) {
      return !!v(this, e);
    },
    set: function (e, t) {
      var n = v(this, e);
      n ? n[1] = t : this.entries.push([e, t]);
    },
    delete: function (e) {
      var t = p(this.entries, function (t) {
        return t[0] === e;
      });
      return ~t && this.entries.splice(t, 1), !!~t;
    }
  }, e.exports = {
    getConstructor: function (e, t, n, u) {
      var d = e(function (e, a) {
          s(e, d, t), m(e, {
            type: t,
            id: h++,
            frozen: void 0
          }), void 0 != a && o(a, e[u], e, n);
        }),
        f = g(t),
        p = function (e, t, n) {
          var a = f(e),
            l = r(i(t), !0);
          return !0 === l ? b(a).set(t, n) : l[a.id] = n, e;
        };
      return a(d.prototype, {
        delete: function (e) {
          var t = f(this);
          if (!l(e)) return !1;
          var n = r(e);
          return !0 === n ? b(t)["delete"](e) : n && c(n, t.id) && delete n[t.id];
        },
        has: function (e) {
          var t = f(this);
          if (!l(e)) return !1;
          var n = r(e);
          return !0 === n ? b(t).has(e) : n && c(n, t.id);
        }
      }), a(d.prototype, n ? {
        get: function (e) {
          var t = f(this);
          if (l(e)) {
            var n = r(e);
            return !0 === n ? b(t).get(e) : n ? n[t.id] : void 0;
          }
        },
        set: function (e, t) {
          return p(this, e, t);
        }
      } : {
        add: function (e) {
          return p(this, e, !0);
        }
      }), d;
    }
  };
},
  // Baseline module b64b in js/MenuManage~31ecd969.de60f2fe.js:1:21027
  "0:b64b": function (e, t, n) {
  var a = n("23e7"),
    r = n("7b0b"),
    i = n("df75"),
    l = n("d039"),
    s = l(function () {
      i(1);
    });
  a({
    target: "Object",
    stat: !0,
    forced: s
  }, {
    keys: function (e) {
      return i(r(e));
    }
  });
},
  // Baseline module c5a1 in js/MenuManage~31ecd969.de60f2fe.js:1:21198
  "0:c5a1": function (e, t, n) {
  "use strict";

  n.d(t, "m", function () {
    return r;
  }), n.d(t, "k", function () {
    return i;
  }), n.d(t, "g", function () {
    return l;
  }), n.d(t, "b", function () {
    return s;
  }), n.d(t, "l", function () {
    return o;
  }), n.d(t, "r", function () {
    return u;
  }), n.d(t, "s", function () {
    return c;
  }), n.d(t, "n", function () {
    return d;
  }), n.d(t, "q", function () {
    return m;
  }), n.d(t, "p", function () {
    return g;
  }), n.d(t, "a", function () {
    return f;
  }), n.d(t, "e", function () {
    return p;
  }), n.d(t, "c", function () {
    return h;
  }), n.d(t, "f", function () {
    return b;
  }), n.d(t, "j", function () {
    return _;
  }), n.d(t, "i", function () {
    return v;
  }), n.d(t, "h", function () {
    return k;
  }), n.d(t, "d", function () {
    return $;
  }), n.d(t, "o", function () {
    return y;
  });
  var a = n("a27e");
  function r(e) {
    return Object(a["a"])({
      url: "menus/getMenuType",
      method: "post",
      data: e
    });
  }
  function i(e) {
    return Object(a["a"])({
      url: "menus/getMenu",
      method: "post",
      data: e
    });
  }
  function l(e) {
    return Object(a["a"])({
      url: "menus/editMenuActive",
      method: "post",
      data: e
    });
  }
  function s(e) {
    return Object(a["a"])({
      url: "menus/addMenu",
      method: "post",
      data: e
    });
  }
  function o(e) {
    return Object(a["a"])({
      url: "menus/getMenuList",
      method: "post",
      data: e
    });
  }
  function u(e) {
    return Object(a["a"])({
      url: "menus/setNavList",
      method: "post",
      data: e
    });
  }
  function c(e) {
    return Object(a["a"])({
      url: "menus/setWebNavList",
      method: "post",
      data: e
    });
  }
  function d(e) {
    return Object(a["a"])({
      url: "menus/getNavType",
      method: "post",
      data: e
    });
  }
  function m(e) {
    return Object(a["a"])({
      url: "menus/getSystemNav",
      method: "post",
      data: e
    });
  }
  function g(e) {
    return Object(a["a"])({
      url: "menus/getProductList",
      method: "post",
      data: e
    });
  }
  function f(e) {
    return Object(a["a"])({
      url: "menus/addCustomPage",
      method: "post",
      data: e
    });
  }
  function p(e) {
    return Object(a["a"])({
      url: "menus/delMenu",
      method: "post",
      data: e
    });
  }
  function h(e) {
    return Object(a["a"])({
      url: "menus/addProductPage",
      method: "post",
      data: e
    });
  }
  function b(e) {
    return Object(a["a"])({
      url: "menus/delTwoMenu",
      method: "post",
      data: e
    });
  }
  function _(e) {
    return Object(a["a"])({
      url: "menus/getLang",
      method: "post",
      data: e
    });
  }
  function v(e) {
    return Object(a["a"])({
      url: "menus/getDefaultSenior",
      method: "post",
      data: e
    });
  }
  function k(e) {
    return Object(a["a"])({
      url: "menus/getCreateWebData",
      method: "get",
      params: e
    });
  }
  function $(e) {
    return Object(a["a"])({
      url: "menus/createWebPage",
      method: "post",
      data: e
    });
  }
  function y(e) {
    return Object(a["a"])({
      url: "menus/getOtherMenu",
      method: "post",
      data: e
    });
  }
},
  // Baseline module c76e in js/MenuManage~31ecd969.de60f2fe.js:1:23501
  "0:c76e": function (e, t, n) {},
}
