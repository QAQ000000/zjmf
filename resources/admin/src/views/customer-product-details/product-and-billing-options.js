    }), Object(n["a"])(r, "getOsSvg", function (e) {
      var t = 1;
      return t = -1 !== e.toLowerCase().indexOf("windows") ? 1 : -1 !== e.toLowerCase().indexOf("centos") ? 2 : -1 !== e.toLowerCase().indexOf("ubuntu") ? 3 : -1 !== e.toLowerCase().indexOf("debian") ? 4 : -1 !== e.toLowerCase().indexOf("esxi") ? 5 : -1 !== e.toLowerCase().indexOf("xenserver") ? 6 : -1 !== e.toLowerCase().indexOf("freebsd") ? 7 : -1 !== e.toLowerCase().indexOf("fedora") ? 8 : "", t;
    }), Object(n["a"])(r, "getProductsList", async function () {
      const {data} = await Object(f.f)();
      if (data.status !== 200) {
        this.$message.error(data.msg);
        return;
      }
      this.productidOptions = data.client_groups;
    }), Object(n["a"])(r, "getPromo", async function () {
      const {data} = await Object(f.g)();
      if (data.status !== 200) this.$message.error(data.msg);
      this.promoidOptions = [];
      for (const name in data.promo_code) {
        this.promoidOptions.push({promo_codeGroupName: name, child: data.promo_code[name]});
      }
      this.promoidOptions = this.promoidOptions.reverse();
    }), Object(n["a"])(r, "getGetways", async function () {
      const {data} = await Object(f.d)();
      if (data.status !== 200) {
        this.$message.error(data.msg);
        return;
      }
      this.paymentOptions = data.gateway;
