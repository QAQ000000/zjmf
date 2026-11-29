export default {
  // Baseline module 6a8e in js/PaymentInterface~f71cff67.5d2213d1.js:1:97
  "0:6a8e": function (t, e, a) {
  "use strict";

  a.d(e, "f", function () {
    return l;
  }), a.d(e, "g", function () {
    return r;
  }), a.d(e, "d", function () {
    return s;
  }), a.d(e, "c", function () {
    return i;
  }), a.d(e, "b", function () {
    return o;
  }), a.d(e, "e", function () {
    return c;
  }), a.d(e, "h", function () {
    return u;
  }), a.d(e, "j", function () {
    return p;
  }), a.d(e, "i", function () {
    return d;
  }), a.d(e, "a", function () {
    return g;
  });
  var n = a("a27e");
  function l(t, e) {
    return Object(n["a"])({
      url: "common/get_product_list",
      params: {
        type: t,
        id: e
      }
    });
  }
  function r(t) {
    return Object(n["a"])({
      url: "common/get_promo_code",
      params: {
        type: t
      }
    });
  }
  function s() {
    return Object(n["a"])({
      url: "common/get_getways"
    });
  }
  function i(t) {
    return Object(n["a"])({
      url: "common/get_email_tem",
      params: {
        type: t
      }
    });
  }
  function o() {
    return Object(n["a"])({
      url: "common/get_client_groups"
    });
  }
  function c(t) {
    return Object(n["a"])({
      url: "common/host_list",
      params: {
        uid: t
      }
    });
  }
  function u() {
    return Object(n["a"])({
      url: "common/get_sms_country"
    });
  }
  function p() {
    return Object(n["a"])({
      url: "common/product_config_options"
    });
  }
  function d(t) {
    return Object(n["a"])({
      url: "common/get_upstream_ticket_department_list",
      params: {
        id: t
      }
    });
  }
  function g(t) {
    return Object(n["a"])({
      url: "check_product_as",
      method: "post",
      data: t
    });
  }
},
}
