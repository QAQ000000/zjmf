export default {
  // Baseline module 129f in js/CustomerGroup~31ecd969.2f2be872.js:1:94
  "0:129f": function (t, e) {
  t.exports = Object.is || function (t, e) {
    return t === e ? 0 !== t || 1 / t === 1 / e : t != t && e != e;
  };
},
  // Baseline module 841c in js/CustomerGroup~31ecd969.2f2be872.js:1:21066
  "0:841c": function (t, e, a) {
  "use strict";

  var r = a("d784"),
    n = a("825a"),
    s = a("1d80"),
    o = a("129f"),
    i = a("14c3");
  r("search", 1, function (t, e, a) {
    return [function (e) {
      var a = s(this),
        r = void 0 == e ? void 0 : e[t];
      return void 0 !== r ? r.call(e, a) : new RegExp(e)[t](String(a));
    }, function (t) {
      var r = a(e, t, this);
      if (r.done) return r.value;
      var s = n(t),
        l = String(this),
        u = s.lastIndex;
      o(u, 0) || (s.lastIndex = 0);
      var c = i(s, l);
      return o(s.lastIndex, u) || (s.lastIndex = u), null === c ? -1 : c.index;
    }];
  });
},
  // Baseline module a457 in js/CustomerGroup~31ecd969.2f2be872.js:1:21509
  "0:a457": function (t, e, a) {},
  // Baseline module e22a in js/CustomerGroup~31ecd969.2f2be872.js:1:21532
  "0:e22a": function (t, e, a) {
  "use strict";

  var r = a("a457"),
    n = a.n(r);
  n.a;
},
}
