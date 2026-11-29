export default {
  // Baseline module 129f in js/SystemAdminLog~31ecd969.8bbb5d1f.js:1:95
  "0:129f": function (e, t) {
  e.exports = Object.is || function (e, t) {
    return e === t ? 0 !== e || 1 / e === 1 / t : e != e && t != t;
  };
},
  // Baseline module 841c in js/SystemAdminLog~31ecd969.8bbb5d1f.js:1:194
  "0:841c": function (e, t, a) {
  "use strict";

  var r = a("d784"),
    n = a("825a"),
    o = a("1d80"),
    l = a("129f"),
    i = a("14c3");
  r("search", 1, function (e, t, a) {
    return [function (t) {
      var a = o(this),
        r = void 0 == t ? void 0 : t[e];
      return void 0 !== r ? r.call(t, a) : new RegExp(t)[e](String(a));
    }, function (e) {
      var r = a(t, e, this);
      if (r.done) return r.value;
      var o = n(e),
        s = String(this),
        c = o.lastIndex;
      l(c, 0) || (o.lastIndex = 0);
      var u = i(o, s);
      return l(o.lastIndex, c) || (o.lastIndex = c), null === u ? -1 : u.index;
    }];
  });
},
  // Baseline module 90ba in js/SystemAdminLog~31ecd969.8bbb5d1f.js:1:639
  "0:90ba": function (e, t, a) {
  "use strict";

  a.d(t, "k", function () {
    return n;
  }), a.d(t, "a", function () {
    return o;
  }), a.d(t, "i", function () {
    return l;
  }), a.d(t, "g", function () {
    return i;
  }), a.d(t, "f", function () {
    return s;
  }), a.d(t, "j", function () {
    return c;
  }), a.d(t, "h", function () {
    return u;
  }), a.d(t, "b", function () {
    return d;
  }), a.d(t, "d", function () {
    return m;
  }), a.d(t, "c", function () {
    return h;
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
  function o(e) {
    return Object(r["a"])({
      url: "log_record/adminlog",
      params: e
    });
  }
  function l(e) {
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
  function s(e) {
    return Object(r["a"])({
      url: "log_record/emaildetail/" + e
    });
  }
  function c(e) {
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
  function m(e) {
    return Object(r["a"])({
      url: "log_record/delete_log_page",
      params: e
    });
  }
  function h(e) {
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
