        planSelectChange: function () {
          var e = this,
            t = localStorage.getItem("priceSubOptionList");
          t && ("nopromo" === this.pricePlan && JSON.parse(t).nopromo.length && (this.subOptionList = JSON.parse(t).nopromo), "year" === this.pricePlan && JSON.parse(t).year.length && (this.subOptionList = JSON.parse(t).year), "large" === this.pricePlan && JSON.parse(t).large.length && (this.subOptionList = JSON.parse(t).large), "rule1" === this.pricePlan && JSON.parse(t).rule1.length && (this.subOptionList = JSON.parse(t).rule1), "rule2" === this.pricePlan && JSON.parse(t).rule2.length && (this.subOptionList = JSON.parse(t).rule2)), this.subOptionList.forEach(function (t) {
            t.child.forEach(function (t) {
              t.price_plan.forEach(function (i) {
                i.ratio = e.planRatioSet(i.payTypeCode), e.ratioChange(t, i);
              });
            });
          }), this.$forceUpdate();
        },
        setRateNone: function () {
          this.subOptionList.forEach(function (e) {
            e.child.forEach(function (e) {
              e.price_plan.forEach(function (e) {
                e.ratio = "-";
              });
            });
          }), this.$forceUpdate();
        },
        planRatioSet: function (e) {
          var t = 1;
          return "nopromo" === this.pricePlan && ("monthly" === e && (t = 1), "quarterly" === e && (t = 3), "semiannually" === e && (t = 6), "annually" === e && (t = 12), "biennially" === e && (t = 24), "triennially" === e && (t = 36), "fourly" === e && (t = 48), "fively" === e && (t = 60), "sixly" === e && (t = 72), "sevenly" === e && (t = 84), "eightly" === e && (t = 96), "ninely" === e && (t = 108), "tenly" === e && (t = 120)), "year" === this.pricePlan && ("monthly" === e && (t = 1), "quarterly" === e && (t = 3), "semiannually" === e && (t = 6), "annually" === e && (t = 10), "biennially" === e && (t = 20), "triennially" === e && (t = 30), "fourly" === e && (t = 40), "fively" === e && (t = 50), "sixly" === e && (t = 60), "sevenly" === e && (t = 70), "eightly" === e && (t = 80), "ninely" === e && (t = 90), "tenly" === e && (t = 100)), "large" === this.pricePlan && ("monthly" === e && (t = 1), "quarterly" === e && (t = 2.7), "semiannually" === e && (t = 5.1), "annually" === e && (t = 8.4), "biennially" === e && (t = 14.4), "triennially" === e && (t = 18), "fourly" === e && (t = 24), "fively" === e && (t = 30), "sixly" === e && (t = 36), "sevenly" === e && (t = 42), "eightly" === e && (t = 48), "ninely" === e && (t = 54), "tenly" === e && (t = 60)), "rule1" === this.pricePlan && ("monthly" === e && (t = 1), "quarterly" === e && (t = 3), "semiannually" === e && (t = 4.8), "annually" === e && (t = 9), "biennially" === e && (t = 16.8), "triennially" === e && (t = 21.6), "fourly" === e && (t = 0), "fively" === e && (t = 0), "sixly" === e && (t = 0), "sevenly" === e && (t = 0), "eightly" === e && (t = 0), "ninely" === e && (t = 0), "tenly" === e && (t = 0)), "rule2" === this.pricePlan && ("monthly" === e && (t = 1), "quarterly" === e && (t = 2.7), "semiannually" === e && (t = 5.1), "annually" === e && (t = 9.6), "biennially" === e && (t = 18), "triennially" === e && (t = 0), "fourly" === e && (t = 0), "fively" === e && (t = 0), "sixly" === e && (t = 0), "sevenly" === e && (t = 0), "eightly" === e && (t = 0), "ninely" === e && (t = 0), "tenly" === e && (t = 0)), parseFloat(t).toFixed(2);
        },
        localConfigRatioSet: function () {
          "nopromo" === this.pricePlan && localStorage.setItem("localConfigRatio", JSON.stringify({
            monthly: parseFloat(1).toFixed(2),
            quarterly: parseFloat(3).toFixed(2),
            semiannually: parseFloat(6).toFixed(2),
            annually: parseFloat(12).toFixed(2),
            biennially: parseFloat(24).toFixed(2),
            triennially: parseFloat(36).toFixed(2),
            fourly: parseFloat(48).toFixed(2),
            fively: parseFloat(60).toFixed(2),
            sixly: parseFloat(72).toFixed(2),
            sevenly: parseFloat(84).toFixed(2),
            eightly: parseFloat(96).toFixed(2),
            ninely: parseFloat(108).toFixed(2),
            tenly: parseFloat(120).toFixed(2)
          })), "year" === this.pricePlan && localStorage.setItem("localConfigRatio", JSON.stringify({
            monthly: parseFloat(1).toFixed(2),
            quarterly: parseFloat(3).toFixed(2),
            semiannually: parseFloat(6).toFixed(2),
            annually: parseFloat(10).toFixed(2),
            biennially: parseFloat(20).toFixed(2),
            triennially: parseFloat(30).toFixed(2),
            fourly: parseFloat(40).toFixed(2),
            fively: parseFloat(50).toFixed(2),
            sixly: parseFloat(60).toFixed(2),
            sevenly: parseFloat(70).toFixed(2),
            eightly: parseFloat(80).toFixed(2),
            ninely: parseFloat(90).toFixed(2),
            tenly: parseFloat(100).toFixed(2)
          })), "large" === this.pricePlan && localStorage.setItem("localConfigRatio", JSON.stringify({
            monthly: parseFloat(1).toFixed(2),
            quarterly: parseFloat(2.7).toFixed(2),
            semiannually: parseFloat(5.1).toFixed(2),
            annually: parseFloat(8.4).toFixed(2),
            biennially: parseFloat(14.4).toFixed(2),
            triennially: parseFloat(18).toFixed(2),
            fourly: parseFloat(24).toFixed(2),
            fively: parseFloat(30).toFixed(2),
            sixly: parseFloat(36).toFixed(2),
            sevenly: parseFloat(42).toFixed(2),
            eightly: parseFloat(48).toFixed(2),
            ninely: parseFloat(54).toFixed(2),
            tenly: parseFloat(60).toFixed(2)
          })), "rule1" === this.pricePlan && localStorage.setItem("localConfigRatio", JSON.stringify({
            monthly: parseFloat(1).toFixed(2),
            quarterly: parseFloat(3).toFixed(2),
            semiannually: parseFloat(4.8).toFixed(2),
            annually: parseFloat(9).toFixed(2),
            biennially: parseFloat(16.8).toFixed(2),
            triennially: parseFloat(21.6).toFixed(2),
            fourly: parseFloat(0).toFixed(2),
            fively: parseFloat(0).toFixed(2),
            sixly: parseFloat(0).toFixed(2),
            sevenly: parseFloat(0).toFixed(2),
            eightly: parseFloat(0).toFixed(2),
            ninely: parseFloat(0).toFixed(2),
            tenly: parseFloat(0).toFixed(2)
          })), "rule2" === this.pricePlan && localStorage.setItem("localConfigRatio", JSON.stringify({
            monthly: parseFloat(1).toFixed(2),
            quarterly: parseFloat(2.7).toFixed(2),
            semiannually: parseFloat(5.1).toFixed(2),
            annually: parseFloat(9.6).toFixed(2),
            biennially: parseFloat(18).toFixed(2),
            triennially: parseFloat(0).toFixed(2),
            fourly: parseFloat(0).toFixed(2),
            fively: parseFloat(0).toFixed(2),
            sixly: parseFloat(0).toFixed(2),
            sevenly: parseFloat(0).toFixed(2),
            eightly: parseFloat(0).toFixed(2),
            ninely: parseFloat(0).toFixed(2),
            tenly: parseFloat(0).toFixed(2)
          }));
        },
        setupfeeChange: function (e, t, i) {
          var a = this;
          "close" !== this.pricePlan && (this.calcTimer && clearTimeout(this.calcTimer), this.calcTimer = setTimeout(function () {
            t.setupPrice.forEach(function (e) {
              "ontrialfee" !== e.payTypeCode && ("msetupfee" === i.payTypeCode && "msetupfee" !== e.payTypeCode && (e.price = parseFloat(i.price).toFixed(2)), "qsetupfee" === i.payTypeCode && "qsetupfee" !== e.payTypeCode && (a.existCycle("monthly") || (e.price = parseFloat(i.price).toFixed(2))), "ssetupfee" === i.payTypeCode && "ssetupfee" !== e.payTypeCode && (a.existCycle("monthly") || a.existCycle("quarterly") || (e.price = parseFloat(i.price).toFixed(2))), "asetupfee" === i.payTypeCode && "asetupfee" !== e.payTypeCode && (a.existCycle("monthly") || a.existCycle("quarterly") || a.existCycle("semiannually") || (e.price = parseFloat(i.price).toFixed(2))), "bsetupfee" === i.payTypeCode && "bsetupfee" !== e.payTypeCode && (a.existCycle("monthly") || a.existCycle("quarterly") || a.existCycle("semiannually") || a.existCycle("annually") || (e.price = parseFloat(i.price).toFixed(2))), "tsetupfee" === i.payTypeCode && "tsetupfee" !== e.payTypeCode && (a.existCycle("monthly") || a.existCycle("quarterly") || a.existCycle("semiannually") || a.existCycle("annually") || a.existCycle("biennially") || (e.price = parseFloat(i.price).toFixed(2))), "foursetupfee" === i.payTypeCode && "foursetupfee" !== e.payTypeCode && (a.existCycle("monthly") || a.existCycle("quarterly") || a.existCycle("semiannually") || a.existCycle("annually") || a.existCycle("biennially") || a.existCycle("triennially") || (e.price = parseFloat(i.price).toFixed(2))), "fivesetupfee" === i.payTypeCode && "fivesetupfee" !== e.payTypeCode && (a.existCycle("monthly") || a.existCycle("quarterly") || a.existCycle("semiannually") || a.existCycle("annually") || a.existCycle("biennially") || a.existCycle("triennially") || a.existCycle("fourly") || (e.price = parseFloat(i.price).toFixed(2))), "sixsetupfee" === i.payTypeCode && "sixsetupfee" !== e.payTypeCode && (a.existCycle("monthly") || a.existCycle("quarterly") || a.existCycle("semiannually") || a.existCycle("annually") || a.existCycle("biennially") || a.existCycle("triennially") || a.existCycle("fourly") || a.existCycle("fively") || (e.price = parseFloat(i.price).toFixed(2))), "sevensetupfee" === i.payTypeCode && "sevensetupfee" !== e.payTypeCode && (a.existCycle("monthly") || a.existCycle("quarterly") || a.existCycle("semiannually") || a.existCycle("annually") || a.existCycle("biennially") || a.existCycle("triennially") || a.existCycle("fourly") || a.existCycle("fively") || a.existCycle("sixly") || (e.price = parseFloat(i.price).toFixed(2))), "eightsetupfee" === i.payTypeCode && "eightsetupfee" !== e.payTypeCode && (a.existCycle("monthly") || a.existCycle("quarterly") || a.existCycle("semiannually") || a.existCycle("annually") || a.existCycle("biennially") || a.existCycle("triennially") || a.existCycle("fourly") || a.existCycle("fively") || a.existCycle("sixly") || a.existCycle("sevenly") || (e.price = parseFloat(i.price).toFixed(2))), "ninesetupfee" === i.payTypeCode && "ninesetupfee" !== e.payTypeCode && (a.existCycle("monthly") || a.existCycle("quarterly") || a.existCycle("semiannually") || a.existCycle("annually") || a.existCycle("biennially") || a.existCycle("triennially") || a.existCycle("fourly") || a.existCycle("fively") || a.existCycle("sixly") || a.existCycle("sevenly") || a.existCycle("eightly") || (e.price = parseFloat(i.price).toFixed(2))));
            });
          }, 500)), this.saveEditPlan();
        },
        priceChange: function (e, t, i) {
          var a = this;
          "close" !== this.pricePlan && (this.calcTimer && clearTimeout(this.calcTimer), this.calcTimer = setTimeout(function () {
            t.price.forEach(function (e) {
              "ontrial" !== e.payTypeCode && t.price_plan.forEach(function (o) {
                o.payTypeCode === e.payTypeCode && ("monthly" === i.payTypeCode && "monthly" !== e.payTypeCode && (e.price = parseFloat(a.getCurrPrice(t, "monthly") / a.getCurrRatio(t, "monthly") * o.ratio).toFixed(2)), "quarterly" === i.payTypeCode && ("quarterly" === e.payTypeCode || a.existCycle("monthly") ? a.setRatio(t, e, o, i) : e.price = parseFloat(a.getCurrPrice(t, "quarterly") / a.getCurrRatio(t, "quarterly") * o.ratio).toFixed(2)), "semiannually" === i.payTypeCode && ("semiannually" === e.payTypeCode || a.existCycle("monthly") || a.existCycle("quarterly") ? a.setRatio(t, e, o, i) : e.price = parseFloat(a.getCurrPrice(t, "semiannually") / a.getCurrRatio(t, "semiannually") * o.ratio).toFixed(2)), "annually" === i.payTypeCode && ("annually" === e.payTypeCode || a.existCycle("monthly") || a.existCycle("quarterly") || a.existCycle("semiannually") ? a.setRatio(t, e, o, i) : e.price = parseFloat(a.getCurrPrice(t, "annually") / a.getCurrRatio(t, "annually") * o.ratio).toFixed(2)), "biennially" === i.payTypeCode && ("biennially" === e.payTypeCode || a.existCycle("monthly") || a.existCycle("quarterly") || a.existCycle("semiannually") || a.existCycle("annually") ? a.setRatio(t, e, o, i) : e.price = parseFloat(a.getCurrPrice(t, "biennially") / a.getCurrRatio(t, "biennially") * o.ratio).toFixed(2)), "triennially" === i.payTypeCode && ("triennially" === e.payTypeCode || a.existCycle("monthly") || a.existCycle("quarterly") || a.existCycle("semiannually") || a.existCycle("annually") || a.existCycle("biennially") ? a.setRatio(t, e, o, i) : e.price = parseFloat(a.getCurrPrice(t, "triennially") / a.getCurrRatio(t, "triennially") * o.ratio).toFixed(2)), "fourly" === i.payTypeCode && ("fourly" === e.payTypeCode || a.existCycle("monthly") || a.existCycle("quarterly") || a.existCycle("semiannually") || a.existCycle("annually") || a.existCycle("biennially") || a.existCycle("triennially") ? a.setRatio(t, e, o, i) : e.price = parseFloat(a.getCurrPrice(t, "fourly") / a.getCurrRatio(t, "fourly") * o.ratio).toFixed(2)), "fively" === i.payTypeCode && ("fively" === e.payTypeCode || a.existCycle("monthly") || a.existCycle("quarterly") || a.existCycle("semiannually") || a.existCycle("annually") || a.existCycle("biennially") || a.existCycle("triennially") || a.existCycle("fourly") ? a.setRatio(t, e, o, i) : e.price = parseFloat(a.getCurrPrice(t, "fively") / a.getCurrRatio(t, "fively") * o.ratio).toFixed(2)), "sixly" === i.payTypeCode && ("sixly" === e.payTypeCode || a.existCycle("monthly") || a.existCycle("quarterly") || a.existCycle("semiannually") || a.existCycle("annually") || a.existCycle("biennially") || a.existCycle("triennially") || a.existCycle("fourly") || a.existCycle("fively") ? a.setRatio(t, e, o, i) : e.price = parseFloat(a.getCurrPrice(t, "sixly") / a.getCurrRatio(t, "sixly") * o.ratio).toFixed(2)), "sevenly" === i.payTypeCode && ("sevenly" === e.payTypeCode || a.existCycle("monthly") || a.existCycle("quarterly") || a.existCycle("semiannually") || a.existCycle("annually") || a.existCycle("biennially") || a.existCycle("triennially") || a.existCycle("fourly") || a.existCycle("fively") || a.existCycle("sixly") ? a.setRatio(t, e, o, i) : e.price = parseFloat(a.getCurrPrice(t, "sevenly") / a.getCurrRatio(t, "sevenly") * o.ratio).toFixed(2)), "eightly" === i.payTypeCode && ("eightly" === e.payTypeCode || a.existCycle("monthly") || a.existCycle("quarterly") || a.existCycle("semiannually") || a.existCycle("annually") || a.existCycle("biennially") || a.existCycle("triennially") || a.existCycle("fourly") || a.existCycle("fively") || a.existCycle("sixly") || a.existCycle("sevenly") ? a.setRatio(t, e, o, i) : e.price = parseFloat(a.getCurrPrice(t, "eightly") / a.getCurrRatio(t, "eightly") * o.ratio).toFixed(2)), "ninely" === i.payTypeCode && ("ninely" === e.payTypeCode || a.existCycle("monthly") || a.existCycle("quarterly") || a.existCycle("semiannually") || a.existCycle("annually") || a.existCycle("biennially") || a.existCycle("triennially") || a.existCycle("fourly") || a.existCycle("fively") || a.existCycle("sixly") || a.existCycle("sevenly") || a.existCycle("eightly") ? a.setRatio(t, e, o, i) : e.price = parseFloat(a.getCurrPrice(t, "ninely") / a.getCurrRatio(t, "ninely") * o.ratio).toFixed(2)), "tenly" === i.payTypeCode && ("tenly" === e.payTypeCode || a.existCycle("monthly") || a.existCycle("quarterly") || a.existCycle("semiannually") || a.existCycle("annually") || a.existCycle("biennially") || a.existCycle("triennially") || a.existCycle("fourly") || a.existCycle("fively") || a.existCycle("sixly") || a.existCycle("sevenly") || a.existCycle("eightly") || a.existCycle("ninely")) && a.setRatio(t, e, o, i));
              });
            });
          }, 500)), this.saveEditPlan();
        },
        ratioChange: function (e, t) {
          var i = this;
          "close" !== this.pricePlan && e.price.forEach(function (a) {
            a.payTypeCode === t.payTypeCode && (i.existCycle("monthly") && (a.price = parseFloat(i.getCurrPrice(e, "monthly") / i.getCurrRatio(e, "monthly") * t.ratio).toFixed(2)), !i.existCycle("monthly") && i.existCycle("quarterly") && (a.price = parseFloat(i.getCurrPrice(e, "quarterly") / i.getCurrRatio(e, "quarterly") * t.ratio).toFixed(2)), i.existCycle("monthly") || i.existCycle("quarterly") || !i.existCycle("semiannually") || (a.price = parseFloat(i.getCurrPrice(e, "semiannually") / i.getCurrRatio(e, "semiannually") * t.ratio).toFixed(2)), i.existCycle("monthly") || i.existCycle("quarterly") || i.existCycle("semiannually") || !i.existCycle("annually") || (a.price = parseFloat(i.getCurrPrice(e, "annually") / i.getCurrRatio(e, "annually") * t.ratio).toFixed(2)), i.existCycle("monthly") || i.existCycle("quarterly") || i.existCycle("semiannually") || i.existCycle("annually") || !i.existCycle("biennially") || (a.price = parseFloat(i.getCurrPrice(e, "biennially") / i.getCurrRatio(e, "biennially") * t.ratio).toFixed(2)), i.existCycle("monthly") || i.existCycle("quarterly") || i.existCycle("semiannually") || i.existCycle("annually") || i.existCycle("biennially") || !i.existCycle("triennially") || (a.price = parseFloat(i.getCurrPrice(e, "triennially") / i.getCurrRatio(e, "triennially") * t.ratio).toFixed(2)), i.existCycle("monthly") || i.existCycle("quarterly") || i.existCycle("semiannually") || i.existCycle("annually") || i.existCycle("biennially") || i.existCycle("triennially") || !i.existCycle("fourly") || (a.price = parseFloat(i.getCurrPrice(e, "fourly") / i.getCurrRatio(e, "fourly") * t.ratio).toFixed(2)), i.existCycle("monthly") || i.existCycle("quarterly") || i.existCycle("semiannually") || i.existCycle("annually") || i.existCycle("biennially") || i.existCycle("triennially") || i.existCycle("fourly") || !i.existCycle("fively") || (a.price = parseFloat(i.getCurrPrice(e, "fively") / i.getCurrRatio(e, "fively") * t.ratio).toFixed(2)), i.existCycle("monthly") || i.existCycle("quarterly") || i.existCycle("semiannually") || i.existCycle("annually") || i.existCycle("biennially") || i.existCycle("triennially") || i.existCycle("fourly") || i.existCycle("fively") || !i.existCycle("sixly") || (a.price = parseFloat(i.getCurrPrice(e, "sixly") / i.getCurrRatio(e, "sixly") * t.ratio).toFixed(2)), i.existCycle("monthly") || i.existCycle("quarterly") || i.existCycle("semiannually") || i.existCycle("annually") || i.existCycle("biennially") || i.existCycle("triennially") || i.existCycle("fourly") || i.existCycle("fively") || i.existCycle("sixly") || !i.existCycle("sevenly") || (a.price = parseFloat(i.getCurrPrice(e, "sevenly") / i.getCurrRatio(e, "sevenly") * t.ratio).toFixed(2)), i.existCycle("monthly") || i.existCycle("quarterly") || i.existCycle("semiannually") || i.existCycle("annually") || i.existCycle("biennially") || i.existCycle("triennially") || i.existCycle("fourly") || i.existCycle("fively") || i.existCycle("sixly") || i.existCycle("sevenly") || !i.existCycle("eightly") || (a.price = parseFloat(i.getCurrPrice(e, "eightly") / i.getCurrRatio(e, "eightly") * t.ratio).toFixed(2)), i.existCycle("monthly") || i.existCycle("quarterly") || i.existCycle("semiannually") || i.existCycle("annually") || i.existCycle("biennially") || i.existCycle("triennially") || i.existCycle("fourly") || i.existCycle("fively") || i.existCycle("sixly") || i.existCycle("sevenly") || i.existCycle("eightly") || !i.existCycle("ninely") || (a.price = parseFloat(i.getCurrPrice(e, "ninely") / i.getCurrRatio(e, "ninely") * t.ratio).toFixed(2)), i.existCycle("monthly") || i.existCycle("quarterly") || i.existCycle("semiannually") || i.existCycle("annually") || i.existCycle("biennially") || i.existCycle("triennially") || i.existCycle("fourly") || i.existCycle("fively") || i.existCycle("sixly") || i.existCycle("sevenly") || i.existCycle("eightly") || i.existCycle("ninely") || !i.existCycle("tenly") || (a.price = parseFloat(i.getCurrPrice(e, "tenly") / i.getCurrRatio(e, "tenly") * t.ratio).toFixed(2)));
          });
        },
        getCurrPrice: function (e, t) {
          return Number(e.price.filter(function (e) {
            return e.payTypeCode === t;
          })[0].price);
        },
        getCurrRatio: function (e, t) {
          return Number(e.price_plan.filter(function (e) {
            return e.payTypeCode === t;
          })[0].ratio);
        },
        existCycle: function (e) {
          return this.payTypeTitleList.map(function (e) {
            return e.value;
          }).includes(e);
        },
        saveEditPlan: function () {
          "nopromo" === this.pricePlan && (this.priceSubOptionList.nopromo = JSON.parse(JSON.stringify(this.subOptionList))), "year" === this.pricePlan && (this.priceSubOptionList.year = JSON.parse(JSON.stringify(this.subOptionList))), "large" === this.pricePlan && (this.priceSubOptionList.large = JSON.parse(JSON.stringify(this.subOptionList))), "rule1" === this.pricePlan && (this.priceSubOptionList.rule1 = JSON.parse(JSON.stringify(this.subOptionList))), "rule2" === this.pricePlan && (this.priceSubOptionList.rule2 = JSON.parse(JSON.stringify(this.subOptionList))), localStorage.setItem("priceSubOptionList", JSON.stringify(this.priceSubOptionList));
        },
        setPriceByRatio: function (e, t) {
          var i = this.getCurrPrice(e, t) / this.getCurrRatio(e, t);
          setTimeout(function () {
            e.price.forEach(function (a) {
              "ontrial" !== a.payTypeCode && e.price_plan.forEach(function (e) {
                e.payTypeCode === a.payTypeCode && a.payTypeCode !== t && (a.price = parseFloat(i * e.ratio).toFixed(2));
              });
            });
          }, 2e3);
        },
        setRatio: function (e, t, i, a) {
          this.existCycle("monthly") && (this.getCurrPrice(e, "monthly") ? i.ratio = parseFloat(t.price / (this.getCurrPrice(e, "monthly") / this.getCurrRatio(e, "monthly"))).toFixed(2) : this.setPriceByRatio(e, a.payTypeCode)), !this.existCycle("monthly") && this.existCycle("quarterly") && (this.getCurrPrice(e, "quarterly") ? i.ratio = parseFloat(t.price / (this.getCurrPrice(e, "quarterly") / this.getCurrRatio(e, "quarterly"))).toFixed(2) : this.setPriceByRatio(e, a.payTypeCode)), this.existCycle("monthly") || this.existCycle("quarterly") || !this.existCycle("semiannually") || (this.getCurrPrice(e, "semiannually") ? i.ratio = parseFloat(t.price / (this.getCurrPrice(e, "semiannually") / this.getCurrRatio(e, "semiannually"))).toFixed(2) : this.setPriceByRatio(e, a.payTypeCode)), this.existCycle("monthly") || this.existCycle("quarterly") || this.existCycle("semiannually") || !this.existCycle("annually") || (this.getCurrPrice(e, "annually") ? i.ratio = parseFloat(t.price / (this.getCurrPrice(e, "annually") / this.getCurrRatio(e, "annually"))).toFixed(2) : this.setPriceByRatio(e, a.payTypeCode)), this.existCycle("monthly") || this.existCycle("quarterly") || this.existCycle("semiannually") || this.existCycle("annually") || !this.existCycle("biennially") || (this.getCurrPrice(e, "biennially") ? i.ratio = parseFloat(t.price / (this.getCurrPrice(e, "biennially") / this.getCurrRatio(e, "biennially"))).toFixed(2) : this.setPriceByRatio(e, a.payTypeCode)), this.existCycle("monthly") || this.existCycle("quarterly") || this.existCycle("semiannually") || this.existCycle("annually") || this.existCycle("biennially") || !this.existCycle("triennially") || (this.getCurrPrice(e, "triennially") ? i.ratio = parseFloat(t.price / (this.getCurrPrice(e, "triennially") / this.getCurrRatio(e, "triennially"))).toFixed(2) : this.setPriceByRatio(e, a.payTypeCode)), this.existCycle("monthly") || this.existCycle("quarterly") || this.existCycle("semiannually") || this.existCycle("annually") || this.existCycle("biennially") || this.existCycle("triennially") || !this.existCycle("fourly") || (this.getCurrPrice(e, "fourly") ? i.ratio = parseFloat(t.price / (this.getCurrPrice(e, "fourly") / this.getCurrRatio(e, "fourly"))).toFixed(2) : this.setPriceByRatio(e, a.payTypeCode)), this.existCycle("monthly") || this.existCycle("quarterly") || this.existCycle("semiannually") || this.existCycle("annually") || this.existCycle("biennially") || this.existCycle("triennially") || this.existCycle("fourly") || !this.existCycle("fively") || (this.getCurrPrice(e, "fively") ? i.ratio = parseFloat(t.price / (this.getCurrPrice(e, "fively") / this.getCurrRatio(e, "fively"))).toFixed(2) : this.setPriceByRatio(e, a.payTypeCode)), this.existCycle("monthly") || this.existCycle("quarterly") || this.existCycle("semiannually") || this.existCycle("annually") || this.existCycle("biennially") || this.existCycle("triennially") || this.existCycle("fourly") || this.existCycle("fively") || !this.existCycle("sixly") || (this.getCurrPrice(e, "sixly") ? i.ratio = parseFloat(t.price / (this.getCurrPrice(e, "sixly") / this.getCurrRatio(e, "sixly"))).toFixed(2) : this.setPriceByRatio(e, a.payTypeCode)), this.existCycle("monthly") || this.existCycle("quarterly") || this.existCycle("semiannually") || this.existCycle("annually") || this.existCycle("biennially") || this.existCycle("triennially") || this.existCycle("fourly") || this.existCycle("fively") || this.existCycle("sixly") || !this.existCycle("sevenly") || (this.getCurrPrice(e, "sevenly") ? i.ratio = parseFloat(t.price / (this.getCurrPrice(e, "sevenly") / this.getCurrRatio(e, "sevenly"))).toFixed(2) : this.setPriceByRatio(e, a.payTypeCode)), this.existCycle("monthly") || this.existCycle("quarterly") || this.existCycle("semiannually") || this.existCycle("annually") || this.existCycle("biennially") || this.existCycle("triennially") || this.existCycle("fourly") || this.existCycle("fively") || this.existCycle("sixly") || this.existCycle("sevenly") || !this.existCycle("eightly") || (this.getCurrPrice(e, "eightly") ? i.ratio = parseFloat(t.price / (this.getCurrPrice(e, "eightly") / this.getCurrRatio(e, "eightly"))).toFixed(2) : this.setPriceByRatio(e, a.payTypeCode)), this.existCycle("monthly") || this.existCycle("quarterly") || this.existCycle("semiannually") || this.existCycle("annually") || this.existCycle("biennially") || this.existCycle("triennially") || this.existCycle("fourly") || this.existCycle("fively") || this.existCycle("sixly") || this.existCycle("sevenly") || this.existCycle("eightly") || !this.existCycle("ninely") || (this.getCurrPrice(e, "ninely") ? i.ratio = parseFloat(t.price / (this.getCurrPrice(e, "ninely") / this.getCurrRatio(e, "ninely"))).toFixed(2) : this.setPriceByRatio(e, a.payTypeCode));
        },
