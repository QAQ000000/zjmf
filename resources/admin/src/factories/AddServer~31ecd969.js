export default {
  // Baseline module 4764 in js/AddServer~31ecd969.d79cefa2.js:1:7465
  "0:4764": function (e, t, a) {
  "use strict";

  var r = a("7380"),
    s = a.n(r);
  s.a;
},
  // Baseline module 4d63 in js/AddServer~31ecd969.d79cefa2.js:1:7531
  "0:4d63": function (e, t, a) {
  var r = a("83ab"),
    s = a("da84"),
    n = a("94ca"),
    i = a("7156"),
    o = a("9bf2").f,
    l = a("241c").f,
    c = a("44e7"),
    u = a("ad6d"),
    d = a("9f7f"),
    m = a("6eeb"),
    p = a("d039"),
    f = a("69f3").set,
    g = a("2626"),
    _ = a("b622"),
    h = _("match"),
    b = s.RegExp,
    v = b.prototype,
    $ = /a/g,
    w = /a/g,
    x = new b($) !== $,
    D = d.UNSUPPORTED_Y,
    k = r && n("RegExp", !x || D || p(function () {
      return w[h] = !1, b($) != $ || b(w) == w || "/a/i" != b($, "i");
    }));
  if (k) {
    var O = function (e, t) {
        var a,
          r = this instanceof O,
          s = c(e),
          n = void 0 === t;
        if (!r && s && e.constructor === O && n) return e;
        x ? s && !n && (e = e.source) : e instanceof O && (n && (t = u.call(e)), e = e.source), D && (a = !!t && t.indexOf("y") > -1, a && (t = t.replace(/y/g, "")));
        var o = i(x ? new b(e, t) : b(e, t), r ? this : v, O);
        return D && a && f(o, {
          sticky: a
        }), o;
      },
      j = function (e) {
        e in O || o(O, e, {
          configurable: !0,
          get: function () {
            return b[e];
          },
          set: function (t) {
            b[e] = t;
          }
        });
      },
      y = l(b),
      z = 0;
    while (y.length > z) j(y[z++]);
    v.constructor = O, O.prototype = v, m(s, "RegExp", O);
  }
  g("RegExp");
},
  // Baseline module 7380 in js/AddServer~31ecd969.d79cefa2.js:1:8413
  "0:7380": function (e, t, a) {},
  // Baseline module bdf0 in js/AddServer~31ecd969.d79cefa2.js:1:8436
  "0:bdf0": function (e, t, a) {
  "use strict";

  a.d(t, "n", function () {
    return s;
  }), a.d(t, "g", function () {
    return n;
  }), a.d(t, "c", function () {
    return i;
  }), a.d(t, "d", function () {
    return l;
  }), a.d(t, "m", function () {
    return c;
  }), a.d(t, "f", function () {
    return u;
  }), a.d(t, "i", function () {
    return d;
  }), a.d(t, "b", function () {
    return m;
  }), a.d(t, "j", function () {
    return p;
  }), a.d(t, "h", function () {
    return f;
  }), a.d(t, "a", function () {
    return g;
  }), a.d(t, "k", function () {
    return _;
  }), a.d(t, "e", function () {
    return h;
  }), a.d(t, "l", function () {
    return b;
  });
  var r = a("a27e");
  function s(e, t, a, s) {
    return Object(r["a"])({
      url: "servers_list",
      params: {
        limit: e,
        page: t,
        search: a,
        gid: s
      }
    });
  }
  function n(e) {
    return Object(r["a"])({
      url: "delete_servers/".concat(e),
      method: "delete"
    });
  }
  function i() {
    return Object(r["a"])({
      url: "servers_add"
    });
  }
  var o = {
    headers: {
      "Content-Type": "multipart/form-data"
    }
  };
  function l(e) {
    return Object(r["a"])({
      url: "servers_add_post",
      method: "post",
      data: e,
      config: o
    });
  }
  function c(e) {
    return Object(r["a"])({
      url: "edit_servers/".concat(e),
      method: "get"
    });
  }
  function u(e) {
    return Object(r["a"])({
      url: "delete_server_groups/".concat(e),
      method: "delete"
    });
  }
  function d(e) {
    return Object(r["a"])({
      url: "edit_server_groups/".concat(e)
    });
  }
  function m(e) {
    return Object(r["a"])({
      url: "create_groups_post",
      method: "post",
      data: e
    });
  }
  function p(e) {
    return Object(r["a"])({
      url: "edit_server_groups_post",
      method: "post",
      data: e
    });
  }
  function f(e) {
    return Object(r["a"])({
      url: "edit_servers_post",
      method: "post",
      data: e
    });
  }
  function g(e) {
    return Object(r["a"])({
      url: "server_test_link/".concat(e),
      method: "post"
    });
  }
  function _(e, t) {
    return Object(r["a"])({
      url: "groups_list",
      params: {
        limit: e,
        page: t
      }
    });
  }
  function h(e) {
    return Object(r["a"])({
      url: "create_groups"
    });
  }
  function b(e) {
    return Object(r["a"])({
      url: "get_modules_group",
      method: "post",
      data: e
    });
  }
},
}
