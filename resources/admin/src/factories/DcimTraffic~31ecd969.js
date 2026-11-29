export default {
  // Baseline module 129f in js/DcimTraffic~31ecd969.41484962.js:1:92
  "0:129f": function (e, t) {
  e.exports = Object.is || function (e, t) {
    return e === t ? 0 !== e || 1 / e === 1 / t : e != e && t != t;
  };
},
  // Baseline module 7823 in js/DcimTraffic~31ecd969.41484962.js:1:189
  "0:7823": function (e, t, a) {},
  // Baseline module 8418 in js/DcimTraffic~31ecd969.41484962.js:1:212
  "0:8418": function (e, t, a) {
  "use strict";

  var r = a("c04e"),
    s = a("9bf2"),
    l = a("5c6c");
  e.exports = function (e, t, a) {
    var i = r(t);
    i in e ? s.f(e, i, l(0, a)) : e[i] = a;
  };
},
  // Baseline module 841c in js/DcimTraffic~31ecd969.41484962.js:1:357
  "0:841c": function (e, t, a) {
  "use strict";

  var r = a("d784"),
    s = a("825a"),
    l = a("1d80"),
    i = a("129f"),
    n = a("14c3");
  r("search", 1, function (e, t, a) {
    return [function (t) {
      var a = l(this),
        r = void 0 == t ? void 0 : t[e];
      return void 0 !== r ? r.call(t, a) : new RegExp(t)[e](String(a));
    }, function (e) {
      var r = a(t, e, this);
      if (r.done) return r.value;
      var l = s(e),
        c = String(this),
        o = l.lastIndex;
      i(o, 0) || (l.lastIndex = 0);
      var u = n(l, c);
      return i(l.lastIndex, o) || (l.lastIndex = o), null === u ? -1 : u.index;
    }];
  });
},
  // Baseline module 9365 in js/DcimTraffic~31ecd969.41484962.js:1:17166
  "0:9365": function (e, t, a) {
  "use strict";

  var r = a("7823"),
    s = a.n(r);
  s.a;
},
  // Baseline module a434 in js/DcimTraffic~31ecd969.41484962.js:1:17230
  "0:a434": function (e, t, a) {
  "use strict";

  var r = a("23e7"),
    s = a("23cb"),
    l = a("a691"),
    i = a("50c4"),
    n = a("7b0b"),
    c = a("65f0"),
    o = a("8418"),
    u = a("1dde"),
    d = a("ae40"),
    f = u("splice"),
    p = d("splice", {
      ACCESSORS: !0,
      0: 0,
      1: 2
    }),
    m = Math.max,
    g = Math.min,
    b = 9007199254740991,
    h = "Maximum allowed length exceeded";
  r({
    target: "Array",
    proto: !0,
    forced: !f || !p
  }, {
    splice: function (e, t) {
      var a,
        r,
        u,
        d,
        f,
        p,
        _ = n(this),
        w = i(_.length),
        v = s(e, w),
        k = arguments.length;
      if (0 === k ? a = r = 0 : 1 === k ? (a = 0, r = w - v) : (a = k - 2, r = g(m(l(t), 0), w - v)), w + a - r > b) throw TypeError(h);
      for (u = c(_, r), d = 0; d < r; d++) f = v + d, f in _ && o(u, d, _[f]);
      if (u.length = r, a < r) {
        for (d = v; d < w - r; d++) f = d + r, p = d + a, f in _ ? _[p] = _[f] : delete _[p];
        for (d = w; d > w - r + a; d--) delete _[d - 1];
      } else if (a > r) for (d = w - r; d > v; d--) f = d + r - 1, p = d + a - 1, f in _ ? _[p] = _[f] : delete _[p];
      for (d = 0; d < a; d++) _[d + v] = arguments[d + 2];
      return _.length = w - r + a, u;
    }
  });
},
}
