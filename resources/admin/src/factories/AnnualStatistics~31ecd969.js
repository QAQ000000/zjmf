export default {
  // Baseline module 48fb in js/AnnualStatistics~31ecd969.07ecd9f1.js:1:97
  "0:48fb": function (t, e, a) {
  "use strict";

  a.d(e, "e", function () {
    return n;
  }), a.d(e, "d", function () {
    return i;
  }), a.d(e, "b", function () {
    return s;
  }), a.d(e, "c", function () {
    return l;
  }), a.d(e, "a", function () {
    return c;
  });
  var r = a("a27e");
  function n(t) {
    return Object(r["a"])({
      url: "year_reports",
      params: t
    });
  }
  function i() {
    return Object(r["a"])({
      url: "year_reports_chart"
    });
  }
  function s(t) {
    return Object(r["a"])({
      url: "new_client",
      params: t
    });
  }
  function l(t) {
    return Object(r["a"])({
      url: "product_income",
      params: t
    });
  }
  function c(t) {
    return Object(r["a"])({
      url: "forward_client",
      params: t
    });
  }
},
  // Baseline module 8418 in js/AnnualStatistics~31ecd969.07ecd9f1.js:48:135
  "0:8418": function (t, e, a) {
  "use strict";

  var r = a("c04e"),
    n = a("9bf2"),
    i = a("5c6c");
  t.exports = function (t, e, a) {
    var s = r(e);
    s in t ? n.f(t, s, i(0, a)) : t[s] = a;
  };
},
  // Baseline module 99af in js/AnnualStatistics~31ecd969.07ecd9f1.js:48:280
  "0:99af": function (t, e, a) {
  "use strict";

  var r = a("23e7"),
    n = a("d039"),
    i = a("e8b5"),
    s = a("861d"),
    l = a("7b0b"),
    c = a("50c4"),
    o = a("8418"),
    u = a("65f0"),
    d = a("1dde"),
    p = a("b622"),
    f = a("2d00"),
    g = p("isConcatSpreadable"),
    h = 9007199254740991,
    m = "Maximum allowed index exceeded",
    b = f >= 51 || !n(function () {
      var t = [];
      return t[g] = !1, t.concat()[0] !== t;
    }),
    y = d("concat"),
    _ = function (t) {
      if (!s(t)) return !1;
      var e = t[g];
      return void 0 !== e ? !!e : i(t);
    },
    v = !b || !y;
  r({
    target: "Array",
    proto: !0,
    forced: v
  }, {
    concat: function (t) {
      var e,
        a,
        r,
        n,
        i,
        s = l(this),
        d = u(s, 0),
        p = 0;
      for (e = -1, r = arguments.length; e < r; e++) if (i = -1 === e ? s : arguments[e], _(i)) {
        if (n = c(i.length), p + n > h) throw TypeError(m);
        for (a = 0; a < n; a++, p++) a in i && o(d, p, i[a]);
      } else {
        if (p >= h) throw TypeError(m);
        o(d, p++, i);
      }
      return d.length = p, d;
    }
  });
},
  // Baseline module bece in js/AnnualStatistics~31ecd969.07ecd9f1.js:48:1005
  "0:bece": function (t, e, a) {
  "use strict";

  var r = a("c692"),
    n = a.n(r);
  n.a;
},
  // Baseline module c692 in js/AnnualStatistics~31ecd969.07ecd9f1.js:48:1069
  "0:c692": function (t, e, a) {},
}
