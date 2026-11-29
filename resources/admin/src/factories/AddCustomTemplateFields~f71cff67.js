export default {
  // Baseline module 113a in js/AddCustomTemplateFields~f71cff67.def287f0.js:1:104
  "0:113a": function (e, t, a) {
  "use strict";

  a.d(t, "a", function () {
    return n;
  }), a.d(t, "c", function () {
    return s;
  }), a.d(t, "d", function () {
    return i;
  }), a.d(t, "e", function () {
    return l;
  }), a.d(t, "b", function () {
    return o;
  });
  var r = a("a27e");
  function n(e) {
    return Object(r["a"])({
      url: "news/addCustomParam",
      method: "post",
      data: e
    });
  }
  function s(e) {
    return Object(r["a"])({
      url: "news/getCustomParam",
      method: "get",
      params: e
    });
  }
  function i(e) {
    return Object(r["a"])({
      url: "news/getCustomUpdateVal",
      method: "get",
      params: e
    });
  }
  function l(e) {
    return Object(r["a"])({
      url: "news/updateCustomParam",
      method: "post",
      data: e
    });
  }
  function o(e) {
    return Object(r["a"])({
      url: "news/delCustomParam",
      method: "delete",
      data: e
    });
  }
},
}
