export default {
  // Baseline module 8418 in js/CurrencySettings~31ecd969.4a501589.js:1:95
  "0:8418": function (e, t, a) {
  "use strict";

  var r = a("c04e"),
    n = a("9bf2"),
    c = a("5c6c");
  e.exports = function (e, t, a) {
    var l = r(t);
    l in e ? n.f(e, l, c(0, a)) : e[l] = a;
  };
},
  // Baseline module 99af in js/CurrencySettings~31ecd969.4a501589.js:1:240
  "0:99af": function (e, t, a) {
  "use strict";

  var r = a("23e7"),
    n = a("d039"),
    c = a("e8b5"),
    l = a("861d"),
    s = a("7b0b"),
    o = a("50c4"),
    i = a("8418"),
    u = a("65f0"),
    d = a("1dde"),
    f = a("b622"),
    g = a("2d00"),
    m = f("isConcatSpreadable"),
    p = 9007199254740991,
    b = "Maximum allowed index exceeded",
    h = g >= 51 || !n(function () {
      var e = [];
      return e[m] = !1, e.concat()[0] !== e;
    }),
    _ = d("concat"),
    $ = function (e) {
      if (!l(e)) return !1;
      var t = e[m];
      return void 0 !== t ? !!t : c(e);
    },
    v = !h || !_;
  r({
    target: "Array",
    proto: !0,
    forced: v
  }, {
    concat: function (e) {
      var t,
        a,
        r,
        n,
        c,
        l = s(this),
        d = u(l, 0),
        f = 0;
      for (t = -1, r = arguments.length; t < r; t++) if (c = -1 === t ? l : arguments[t], $(c)) {
        if (n = o(c.length), f + n > p) throw TypeError(b);
        for (a = 0; a < n; a++, f++) a in c && i(d, f, c[a]);
      } else {
        if (f >= p) throw TypeError(b);
        i(d, f++, c);
      }
      return d.length = f, d;
    }
  });
},
}
