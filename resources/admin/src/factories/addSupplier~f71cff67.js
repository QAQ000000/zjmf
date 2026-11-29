export default {
  // Baseline module e52a in js/addSupplier~f71cff67.cbc03931.js:1:90
  "0:e52a": function (a, t, e) {
  "use strict";

  e.d(t, "a", function () {
    return s;
  }), e.d(t, "f", function () {
    return n;
  }), e.d(t, "c", function () {
    return l;
  }), e.d(t, "b", function () {
    return o;
  }), e.d(t, "d", function () {
    return i;
  }), e.d(t, "e", function () {
    return m;
  }), e.d(t, "g", function () {
    return c;
  });
  var r = e("a27e");
  function s(a) {
    return Object(r["a"])({
      url: "zjmf_finance_api",
      method: "post",
      data: a
    });
  }
  function n(a) {
    return Object(r["a"])({
      url: "zjmf_finance_api",
      method: "put",
      data: a
    });
  }
  function l(a) {
    return Object(r["a"])({
      url: "zjmf_finance_api/".concat(a)
    });
  }
  function o(a) {
    return Object(r["a"])({
      url: "zjmf_finance_api/".concat(a),
      method: "delete"
    });
  }
  function i(a) {
    return Object(r["a"])({
      url: "zjmf_finance_api",
      params: a
    });
  }
  function m(a) {
    return Object(r["a"])({
      url: "zjmf_finance_api/".concat(a, "/status"),
      method: "post"
    });
  }
  function c(a) {
    return Object(r["a"])({
      url: "zjmf_finance_api/upstreamcredit",
      params: a
    });
  }
},
}
