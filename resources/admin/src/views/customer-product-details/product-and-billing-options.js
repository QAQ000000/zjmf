    }), Object(n["a"])(r, "getOsSvg", function (e) {
      var t = 1;
      return t = -1 !== e.toLowerCase().indexOf("windows") ? 1 : -1 !== e.toLowerCase().indexOf("centos") ? 2 : -1 !== e.toLowerCase().indexOf("ubuntu") ? 3 : -1 !== e.toLowerCase().indexOf("debian") ? 4 : -1 !== e.toLowerCase().indexOf("esxi") ? 5 : -1 !== e.toLowerCase().indexOf("xenserver") ? 6 : -1 !== e.toLowerCase().indexOf("freebsd") ? 7 : -1 !== e.toLowerCase().indexOf("fedora") ? 8 : "", t;
    }), Object(n["a"])(r, "getProductsList", function () {
      var e = this;
      return Object(s["a"])(regeneratorRuntime.mark(function t() {
        var a, r;
        return regeneratorRuntime.wrap(function (t) {
          while (1) switch (t.prev = t.next) {
            case 0:
              return t.next = 2, Object(f["f"])();
            case 2:
              if (a = t.sent, r = a.data, 200 === r.status) {
                t.next = 7;
                break;
              }
              return e.$message.error(r.msg), t.abrupt("return");
            case 7:
              e.productidOptions = r.client_groups;
            case 8:
            case "end":
              return t.stop();
          }
        }, t);
      }))();
    }), Object(n["a"])(r, "getPromo", function () {
      var e = this;
      return Object(s["a"])(regeneratorRuntime.mark(function t() {
        var a, r, n;
        return regeneratorRuntime.wrap(function (t) {
          while (1) switch (t.prev = t.next) {
            case 0:
              return t.next = 2, Object(f["g"])();
            case 2:
              for (n in a = t.sent, r = a.data, 200 !== r.status && e.$message.error(r.msg), e.promoidOptions = [], r.promo_code) e.promoidOptions.push({
                promo_codeGroupName: n,
                child: r.promo_code[n]
              });
              e.promoidOptions = e.promoidOptions.reverse();
            case 8:
            case "end":
              return t.stop();
          }
        }, t);
      }))();
    }), Object(n["a"])(r, "getGetways", function () {
      var e = this;
      return Object(s["a"])(regeneratorRuntime.mark(function t() {
        var a, r;
        return regeneratorRuntime.wrap(function (t) {
          while (1) switch (t.prev = t.next) {
            case 0:
              return t.next = 2, Object(f["d"])();
            case 2:
              if (a = t.sent, r = a.data, 200 === r.status) {
                t.next = 7;
                break;
              }
              return e.$message.error(r.msg), t.abrupt("return");
            case 7:
              e.paymentOptions = r.gateway;
            case 8:
            case "end":
              return t.stop();
          }
        }, t);
      }))();
