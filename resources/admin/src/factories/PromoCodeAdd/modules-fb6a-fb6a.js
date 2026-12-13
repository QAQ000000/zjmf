  // Baseline module fb6a in js/PromoCodeAdd~31ecd969.f088be51.js:1:23977
  "0:fb6a": function (e, t, r) {
  "use strict";

  var a = r("23e7"),
    n = r("861d"),
    o = r("e8b5"),
    i = r("23cb"),
    l = r("50c4"),
    s = r("fc6a"),
    c = r("8418"),
    u = r("b622"),
    p = r("1dde"),
    d = r("ae40"),
    f = p("slice"),
    m = d("slice", {
      ACCESSORS: !0,
      0: 0,
      1: 2
    }),
    _ = u("species"),
    g = [].slice,
    v = Math.max;
  a({
    target: "Array",
    proto: !0,
    forced: !f || !m
  }, {
    slice: function (e, t) {
      var r,
        a,
        u,
        p = s(this),
        d = l(p.length),
        f = i(e, d),
        m = i(void 0 === t ? d : t, d);
      if (o(p) && (r = p.constructor, "function" != typeof r || r !== Array && !o(r.prototype) ? n(r) && (r = r[_], null === r && (r = void 0)) : r = void 0, r === Array || void 0 === r)) return g.call(p, f, m);
      for (a = new (void 0 === r ? Array : r)(v(m - f, 0)), u = 0; f < m; f++, u++) f in p && c(a, u, p[f]);
      return a.length = u, a;
    }
  });
},
