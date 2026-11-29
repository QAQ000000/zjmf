export default {
  // Baseline module 4de4 in js/AddNews~31ecd969.a589d8fd.js:1:88
  "0:4de4": function (e, t, r) {
  "use strict";

  var a = r("23e7"),
    n = r("b727").filter,
    i = r("1dde"),
    s = r("ae40"),
    o = i("filter"),
    l = s("filter");
  a({
    target: "Array",
    proto: !0,
    forced: !o || !l
  }, {
    filter: function (e) {
      return n(this, e, arguments.length > 1 ? arguments[1] : void 0);
    }
  });
},
  // Baseline module 5530 in js/AddNews~31ecd969.a589d8fd.js:1:331
  "0:5530": function (e, t, r) {
  "use strict";

  r.d(t, "a", function () {
    return i;
  });
  r("a4d3"), r("4de4"), r("4160"), r("e439"), r("dbb4"), r("b64b"), r("159b");
  var a = r("ade3");
  function n(e, t) {
    var r = Object.keys(e);
    if (Object.getOwnPropertySymbols) {
      var a = Object.getOwnPropertySymbols(e);
      t && (a = a.filter(function (t) {
        return Object.getOwnPropertyDescriptor(e, t).enumerable;
      })), r.push.apply(r, a);
    }
    return r;
  }
  function i(e) {
    for (var t = 1; t < arguments.length; t++) {
      var r = null != arguments[t] ? arguments[t] : {};
      t % 2 ? n(Object(r), !0).forEach(function (t) {
        Object(a["a"])(e, t, r[t]);
      }) : Object.getOwnPropertyDescriptors ? Object.defineProperties(e, Object.getOwnPropertyDescriptors(r)) : n(Object(r)).forEach(function (t) {
        Object.defineProperty(e, t, Object.getOwnPropertyDescriptor(r, t));
      });
    }
    return e;
  }
},
  // Baseline module 8418 in js/AddNews~31ecd969.a589d8fd.js:1:8381
  "0:8418": function (e, t, r) {
  "use strict";

  var a = r("c04e"),
    n = r("9bf2"),
    i = r("5c6c");
  e.exports = function (e, t, r) {
    var s = a(t);
    s in e ? n.f(e, s, i(0, r)) : e[s] = r;
  };
},
  // Baseline module 94ca2 in js/AddNews~31ecd969.a589d8fd.js:1:8527
  "0:94ca2": function (e, t, r) {
  "use strict";

  r.d(t, "i", function () {
    return n;
  }), r.d(t, "h", function () {
    return i;
  }), r.d(t, "g", function () {
    return s;
  }), r.d(t, "a", function () {
    return o;
  }), r.d(t, "d", function () {
    return l;
  }), r.d(t, "b", function () {
    return c;
  }), r.d(t, "f", function () {
    return u;
  }), r.d(t, "e", function () {
    return d;
  }), r.d(t, "c", function () {
    return m;
  });
  var a = r("a27e");
  function n(e, t, r, n, i) {
    return Object(a["a"])({
      url: "news/list",
      params: {
        page: e,
        limit: t,
        parent_id: r,
        orderby: n,
        sorting: i
      }
    });
  }
  function i(e) {
    return Object(a["a"])({
      url: "news/catspage",
      params: e
    });
  }
  function s(e) {
    return Object(a["a"])({
      url: "news/catelist",
      params: e
    });
  }
  function o(e) {
    return Object(a["a"])({
      url: "news/editcat",
      method: "post",
      data: e
    });
  }
  function l(e) {
    return Object(a["a"])({
      url: "news/cat",
      method: "delete",
      params: {
        id: e
      }
    });
  }
  function c(e) {
    return Object(a["a"])({
      url: "news/editcontent",
      method: "post",
      data: e
    });
  }
  function u(e) {
    return Object(a["a"])({
      url: "news/content",
      params: {
        id: e
      }
    });
  }
  function d(e) {
    return Object(a["a"])({
      url: "news/content",
      method: "delete",
      params: {
        id: e
      }
    });
  }
  function m(e) {
    return Object(a["a"])({
      url: "news/checkalias",
      method: "get",
      params: e
    });
  }
},
  // Baseline module ade3 in js/AddNews~31ecd969.a589d8fd.js:1:9629
  "0:ade3": function (e, t, r) {
  "use strict";

  function a(e, t, r) {
    return t in e ? Object.defineProperty(e, t, {
      value: r,
      enumerable: !0,
      configurable: !0,
      writable: !0
    }) : e[t] = r, e;
  }
  r.d(t, "a", function () {
    return a;
  });
},
  // Baseline module b64b in js/AddNews~31ecd969.a589d8fd.js:1:9818
  "0:b64b": function (e, t, r) {
  var a = r("23e7"),
    n = r("7b0b"),
    i = r("df75"),
    s = r("d039"),
    o = s(function () {
      i(1);
    });
  a({
    target: "Object",
    stat: !0,
    forced: o
  }, {
    keys: function (e) {
      return i(n(e));
    }
  });
},
  // Baseline module dbb4 in js/AddNews~31ecd969.a589d8fd.js:1:9989
  "0:dbb4": function (e, t, r) {
  var a = r("23e7"),
    n = r("83ab"),
    i = r("56ef"),
    s = r("fc6a"),
    o = r("06cf"),
    l = r("8418");
  a({
    target: "Object",
    stat: !0,
    sham: !n
  }, {
    getOwnPropertyDescriptors: function (e) {
      var t,
        r,
        a = s(e),
        n = o.f,
        c = i(a),
        u = {},
        d = 0;
      while (c.length > d) r = n(a, t = c[d++]), void 0 !== r && l(u, t, r);
      return u;
    }
  });
},
  // Baseline module e439 in js/AddNews~31ecd969.a589d8fd.js:1:10265
  "0:e439": function (e, t, r) {
  var a = r("23e7"),
    n = r("d039"),
    i = r("fc6a"),
    s = r("06cf").f,
    o = r("83ab"),
    l = n(function () {
      s(1);
    }),
    c = !o || l;
  a({
    target: "Object",
    stat: !0,
    forced: c,
    sham: !o
  }, {
    getOwnPropertyDescriptor: function (e, t) {
      return s(i(e), t);
    }
  });
},
}
