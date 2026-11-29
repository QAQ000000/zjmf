export default {
  // Baseline module 129f in js/CloudServer~31ecd969.2c694d89.js:1:92
  "0:129f": function (e, t) {
  e.exports = Object.is || function (e, t) {
    return e === t ? 0 !== e || 1 / e === 1 / t : e != e && t != t;
  };
},
  // Baseline module 72ed in js/CloudServer~31ecd969.2c694d89.js:1:191
  "0:72ed": function (e, t, a) {},
  // Baseline module 841c in js/CloudServer~31ecd969.2c694d89.js:1:216
  "0:841c": function (e, t, a) {
  "use strict";

  var r = a("d784"),
    s = a("825a"),
    n = a("1d80"),
    l = a("129f"),
    i = a("14c3");
  r("search", 1, function (e, t, a) {
    return [function (t) {
      var a = n(this),
        r = void 0 == t ? void 0 : t[e];
      return void 0 !== r ? r.call(t, a) : new RegExp(t)[e](String(a));
    }, function (e) {
      var r = a(t, e, this);
      if (r.done) return r.value;
      var n = s(e),
        o = String(this),
        c = n.lastIndex;
      l(c, 0) || (n.lastIndex = 0);
      var d = i(n, o);
      return l(n.lastIndex, c) || (n.lastIndex = c), null === d ? -1 : d.index;
    }];
  });
},
  // Baseline module bc47 in js/CloudServer~31ecd969.2c694d89.js:1:659
  "0:bc47": function (e, t, a) {
  "use strict";

  var r = a("72ed"),
    s = a.n(r);
  s.a;
},
}
