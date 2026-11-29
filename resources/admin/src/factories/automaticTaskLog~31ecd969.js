export default {
  // Baseline module 129f in js/automaticTaskLog~31ecd969.ac7382f4.js:1:97
  "0:129f": function (e, t) {
  e.exports = Object.is || function (e, t) {
    return e === t ? 0 !== e || 1 / e === 1 / t : e != e && t != t;
  };
},
  // Baseline module 26c3 in js/automaticTaskLog~31ecd969.ac7382f4.js:1:196
  "0:26c3": function (e, t, a) {},
  // Baseline module 3750 in js/automaticTaskLog~31ecd969.ac7382f4.js:1:219
  "0:3750": function (e, t, a) {
  "use strict";

  var r = a("26c3"),
    n = a.n(r);
  n.a;
},
  // Baseline module 841c in js/automaticTaskLog~31ecd969.ac7382f4.js:1:5766
  "0:841c": function (e, t, a) {
  "use strict";

  var r = a("d784"),
    n = a("825a"),
    s = a("1d80"),
    c = a("129f"),
    i = a("14c3");
  r("search", 1, function (e, t, a) {
    return [function (t) {
      var a = s(this),
        r = void 0 == t ? void 0 : t[e];
      return void 0 !== r ? r.call(t, a) : new RegExp(t)[e](String(a));
    }, function (e) {
      var r = a(t, e, this);
      if (r.done) return r.value;
      var s = n(e),
        l = String(this),
        o = s.lastIndex;
      c(o, 0) || (s.lastIndex = 0);
      var u = i(s, l);
      return c(s.lastIndex, o) || (s.lastIndex = o), null === u ? -1 : u.index;
    }];
  });
},
  // Baseline module 90ba in js/automaticTaskLog~31ecd969.ac7382f4.js:1:6211
  "0:90ba": function (e, t, a) {
  "use strict";

  a.d(t, "k", function () {
    return n;
  }), a.d(t, "a", function () {
    return s;
  }), a.d(t, "i", function () {
    return c;
  }), a.d(t, "g", function () {
    return i;
  }), a.d(t, "f", function () {
    return l;
  }), a.d(t, "j", function () {
    return o;
  }), a.d(t, "h", function () {
    return u;
  }), a.d(t, "b", function () {
    return d;
  }), a.d(t, "d", function () {
    return h;
  }), a.d(t, "c", function () {
    return p;
  }), a.d(t, "e", function () {
    return g;
  });
  var r = a("a27e");
  function n(e) {
    return Object(r["a"])({
      url: "log_record/systemlog",
      params: e
    });
  }
  function s(e) {
    return Object(r["a"])({
      url: "log_record/adminlog",
      params: e
    });
  }
  function c(e) {
    return Object(r["a"])({
      url: "log_record/notifylog",
      params: e
    });
  }
  function i(e) {
    return Object(r["a"])({
      url: "log_record/emaillog",
      params: e
    });
  }
  function l(e) {
    return Object(r["a"])({
      url: "log_record/emaildetail/" + e
    });
  }
  function o(e) {
    return Object(r["a"])({
      url: "log_record/smslog",
      params: e
    });
  }
  function u(e) {
    return Object(r["a"])({
      url: "log_record/cronsystemlog",
      params: e
    });
  }
  function d(e) {
    return Object(r["a"])({
      url: "log_record/api_log",
      params: e
    });
  }
  function h(e) {
    return Object(r["a"])({
      url: "log_record/delete_log_page",
      params: e
    });
  }
  function p(e) {
    return Object(r["a"])({
      url: "log_record/affirm_delete_log_page",
      params: e
    });
  }
  function g(e) {
    return Object(r["a"])({
      url: "log_record/delete_log",
      method: "delete",
      params: e
    });
  }
},
}
