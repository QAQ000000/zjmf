export default {
  // Baseline module 2f11 in js/EmailEdit~31ecd969.5606c279.js:1:90
  "0:2f11": function (e, t, a) {
  "use strict";

  a.d(t, "i", function () {
    return r;
  }), a.d(t, "a", function () {
    return i;
  }), a.d(t, "c", function () {
    return l;
  }), a.d(t, "j", function () {
    return s;
  }), a.d(t, "e", function () {
    return o;
  }), a.d(t, "b", function () {
    return c;
  }), a.d(t, "d", function () {
    return u;
  }), a.d(t, "h", function () {
    return m;
  }), a.d(t, "g", function () {
    return d;
  }), a.d(t, "f", function () {
    return f;
  }), a.d(t, "l", function () {
    return p;
  }), a.d(t, "k", function () {
    return b;
  });
  var n = a("a27e");
  function r() {
    return Object(n["a"])({
      url: "email_template/email_list"
    });
  }
  function i() {
    return Object(n["a"])({
      url: "email_template/create_template"
    });
  }
  function l(e) {
    return Object(n["a"])({
      url: "email_template/create_template_post",
      method: "post",
      data: e
    });
  }
  function s() {
    return Object(n["a"])({
      url: "email_template/manage_language"
    });
  }
  function o(e) {
    return Object(n["a"])({
      url: "email_template/disabled",
      method: "post",
      data: e
    });
  }
  function c(e) {
    return Object(n["a"])({
      url: "email_template/manage_language_post",
      method: "post",
      data: e
    });
  }
  function u(e) {
    return Object(n["a"])({
      url: "email_template/delete_template/".concat(e),
      method: "delete"
    });
  }
  function m(e) {
    return Object(n["a"])({
      url: "email_template/edit_template/".concat(e)
    });
  }
  function d(e) {
    return Object(n["a"])({
      url: "email_template/edit_template_post",
      method: "post",
      data: e
    });
  }
  function f(e) {
    return Object(n["a"])({
      url: "email_template/disabled_template",
      method: "post",
      data: e
    });
  }
  function p(e) {
    return Object(n["a"])({
      url: "email_template/operator_switch",
      method: "post",
      data: e
    });
  }
  function b(e) {
    return Object(n["a"])({
      url: "config_message/send_email",
      method: "post",
      data: e
    });
  }
},
  // Baseline module 8418 in js/EmailEdit~31ecd969.5606c279.js:1:6994
  "0:8418": function (e, t, a) {
  "use strict";

  var n = a("c04e"),
    r = a("9bf2"),
    i = a("5c6c");
  e.exports = function (e, t, a) {
    var l = n(t);
    l in e ? r.f(e, l, i(0, a)) : e[l] = a;
  };
},
  // Baseline module 99af in js/EmailEdit~31ecd969.5606c279.js:1:7139
  "0:99af": function (e, t, a) {
  "use strict";

  var n = a("23e7"),
    r = a("d039"),
    i = a("e8b5"),
    l = a("861d"),
    s = a("7b0b"),
    o = a("50c4"),
    c = a("8418"),
    u = a("65f0"),
    m = a("1dde"),
    d = a("b622"),
    f = a("2d00"),
    p = d("isConcatSpreadable"),
    b = 9007199254740991,
    _ = "Maximum allowed index exceeded",
    g = f >= 51 || !r(function () {
      var e = [];
      return e[p] = !1, e.concat()[0] !== e;
    }),
    h = m("concat"),
    v = function (e) {
      if (!l(e)) return !1;
      var t = e[p];
      return void 0 !== t ? !!t : i(e);
    },
    $ = !g || !h;
  n({
    target: "Array",
    proto: !0,
    forced: $
  }, {
    concat: function (e) {
      var t,
        a,
        n,
        r,
        i,
        l = s(this),
        m = u(l, 0),
        d = 0;
      for (t = -1, n = arguments.length; t < n; t++) if (i = -1 === t ? l : arguments[t], v(i)) {
        if (r = o(i.length), d + r > b) throw TypeError(_);
        for (a = 0; a < r; a++, d++) a in i && c(m, d, i[a]);
      } else {
        if (d >= b) throw TypeError(_);
        c(m, d++, i);
      }
      return m.length = d, m;
    }
  });
},
  // Baseline module f1b0 in js/EmailEdit~31ecd969.5606c279.js:1:7864
  "0:f1b0": function (e, t, a) {
  "use strict";

  var n = a("fce0"),
    r = a.n(n);
  r.a;
},
  // Baseline module fce0 in js/EmailEdit~31ecd969.5606c279.js:1:7928
  "0:fce0": function (e, t, a) {},
}
