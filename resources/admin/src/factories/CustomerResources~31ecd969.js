export default {
  // Baseline module 129f in js/CustomerResources~31ecd969.c1138a66.js:1:98
  "0:129f": function (e, t) {
  e.exports = Object.is || function (e, t) {
    return e === t ? 0 !== e || 1 / e === 1 / t : e != e && t != t;
  };
},
  // Baseline module 841c in js/CustomerResources~31ecd969.c1138a66.js:1:6826
  "0:841c": function (e, t, a) {
  "use strict";

  var r = a("d784"),
    n = a("825a"),
    s = a("1d80"),
    l = a("129f"),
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
        o = String(this),
        c = s.lastIndex;
      l(c, 0) || (s.lastIndex = 0);
      var u = i(s, o);
      return l(s.lastIndex, c) || (s.lastIndex = c), null === u ? -1 : u.index;
    }];
  });
},
  // Baseline module a2e7 in js/CustomerResources~31ecd969.c1138a66.js:1:7269
  "0:a2e7": function (e, t, a) {
  "use strict";

  a.d(t, "d", function () {
    return n;
  }), a.d(t, "e", function () {
    return s;
  }), a.d(t, "c", function () {
    return l;
  }), a.d(t, "a", function () {
    return i;
  }), a.d(t, "b", function () {
    return o;
  }), a.d(t, "f", function () {
    return c;
  }), a.d(t, "g", function () {
    return u;
  });
  var r = a("a27e");
  function n(e) {
    return Object(r["a"])({
      url: "client_list_resource",
      params: e
    });
  }
  function s() {
    return Object(r["a"])({
      url: "common/sale_list"
    });
  }
  function l(e) {
    return Object(r["a"])({
      url: "bind_sale",
      method: "post",
      data: e
    });
  }
  function i(e) {
    return Object(r["a"])({
      url: "add_record_log",
      method: "post",
      data: e
    });
  }
  function o(e) {
    return Object(r["a"])({
      url: "add_remark_log",
      method: "post",
      data: e
    });
  }
  function c(e) {
    return Object(r["a"])({
      url: "track_record",
      params: e
    });
  }
  function u(e) {
    return Object(r["a"])({
      url: "track_status",
      method: "post",
      data: e
    });
  }
},
}
