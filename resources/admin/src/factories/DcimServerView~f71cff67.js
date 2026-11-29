export default {
  // Baseline module 5446 in js/DcimServerView~f71cff67.ffb2e53f.js:1:93
  "0:5446": function (e, t, r) {
  "use strict";

  r.d(t, "d", function () {
    return i;
  }), r.d(t, "a", function () {
    return s;
  }), r.d(t, "b", function () {
    return l;
  }), r.d(t, "f", function () {
    return o;
  }), r.d(t, "c", function () {
    return n;
  }), r.d(t, "e", function () {
    return c;
  });
  var a = r("a27e");
  function i(e, t, r, i, s) {
    return Object(a["a"])({
      url: "dcim/server",
      params: {
        page: e,
        limit: t,
        orderby: r,
        sort: i,
        search: s
      }
    });
  }
  function s(e) {
    return Object(a["a"])({
      url: "dcim/server",
      method: "post",
      data: e
    });
  }
  function l(e) {
    return Object(a["a"])({
      url: "dcim/server",
      method: "delete",
      data: {
        id: e
      }
    });
  }
  function o(e) {
    return Object(a["a"])({
      url: "dcim/server/".concat(e)
    });
  }
  function n(e) {
    return Object(a["a"])({
      url: "dcim/server",
      method: "put",
      data: e
    });
  }
  function c(e) {
    return Object(a["a"])({
      url: "dcim/server/".concat(e, "/status"),
      method: "post"
    });
  }
},
}
