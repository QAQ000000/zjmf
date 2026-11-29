export default {
  // Baseline module 2dbb in js/ServiceSupport~f71cff67.0527eed5.js:1:95
  "0:2dbb": function (e, t, a) {},
  // Baseline module 6671 in js/ServiceSupport~f71cff67.0527eed5.js:1:14436
  "0:6671": function (e, t, a) {
  "use strict";

  a.d(t, "h", function () {
    return i;
  }), a.d(t, "b", function () {
    return r;
  }), a.d(t, "f", function () {
    return o;
  }), a.d(t, "g", function () {
    return s;
  }), a.d(t, "d", function () {
    return l;
  }), a.d(t, "c", function () {
    return c;
  }), a.d(t, "i", function () {
    return d;
  }), a.d(t, "a", function () {
    return u;
  }), a.d(t, "e", function () {
    return p;
  }), a.d(t, "j", function () {
    return m;
  });
  var n = a("a27e");
  function i(e) {
    return Object(n["a"])({
      url: "downloads/list",
      params: {
        id: e
      }
    });
  }
  function r(e) {
    return Object(n["a"])({
      url: "downloads/create",
      method: "post",
      data: e
    });
  }
  function o(e) {
    return Object(n["a"])({
      url: "downloads/edit",
      params: {
        id: e
      }
    });
  }
  function s(e) {
    return Object(n["a"])({
      url: "downloads/update",
      method: "post",
      data: e
    });
  }
  function l(e) {
    return Object(n["a"])({
      url: "downloads/cat",
      method: "delete",
      params: {
        id: e
      }
    });
  }
  function c(e) {
    return Object(n["a"])({
      url: "downloads/file",
      method: "delete",
      params: {
        id: e
      }
    });
  }
  function d(e) {
    return Object(n["a"])({
      url: "downloads/filepage",
      params: {
        id: e
      }
    });
  }
  function u(e) {
    return Object(n["a"])({
      url: "downloads/addfile",
      method: "post",
      data: e
    });
  }
  function p(e) {
    return Object(n["a"])({
      url: "downloads/savefile",
      method: "post",
      data: e
    });
  }
  function m(e) {
    return Object(n["a"])({
      url: "downloads/updatesort",
      method: "post",
      data: e
    });
  }
},
  // Baseline module d606 in js/ServiceSupport~f71cff67.0527eed5.js:1:15655
  "0:d606": function (e, t, a) {
  "use strict";

  var n = a("2dbb"),
    i = a.n(n);
  i.a;
},
}
