        defaultPlan: function () {
          var e = this;
          (this.tableData || []).forEach(function (t) {
            (t.checkedMonth || t.checkedQuarter || t.checkedHafe || t.checkedYear || t.checkedTwo || t.checkedThree || t.checkedFour || t.checkedFive || t.checkedSix || t.checkedSeven || t.checkedEight || t.checkedNine || t.checkedTen) && (e.pricePlan = "close");
          });
        },
        planSelectChange: function () {
          var e = this,
            t = localStorage.getItem("priceTableData");
          "nopromo" === this.pricePlan ? (t && JSON.parse(t).nopromo.length && (this.tableData = JSON.parse(t).nopromo), (this.tableData || []).forEach(function (r) {
            r.price_plan = {
              monthly: 1,
              quarterly: 3,
              semiannually: 6,
              annually: 12,
              biennially: 24,
              triennially: 36,
              fourly: 48,
              fively: 60,
              sixly: 72,
              sevenly: 84,
              eightly: 96,
              ninely: 108,
              tenly: 120
            }, t && (JSON.parse(t).nopromo.length || e.allPlanChange(r));
          })) : "year" === this.pricePlan ? (t && JSON.parse(t).year.length && (this.tableData = JSON.parse(t).year), (this.tableData || []).forEach(function (r) {
            r.price_plan = {
              monthly: 1,
              quarterly: 3,
              semiannually: 6,
              annually: 10,
              biennially: 20,
              triennially: 30,
              fourly: 40,
              fively: 50,
              sixly: 60,
              sevenly: 70,
              eightly: 80,
              ninely: 90,
              tenly: 100
            }, t && (JSON.parse(t).year.length || e.allPlanChange(r));
          })) : "large" === this.pricePlan ? (t && JSON.parse(t).large.length && (this.tableData = JSON.parse(t).large), (this.tableData || []).forEach(function (r) {
            r.price_plan = {
              monthly: 1,
              quarterly: 2.7,
              semiannually: 5.1,
              annually: 8.4,
              biennially: 14.4,
              triennially: 18,
              fourly: 24,
              fively: 30,
              sixly: 36,
              sevenly: 42,
              eightly: 48,
              ninely: 54,
              tenly: 60
            }, t && (JSON.parse(t).large.length || e.allPlanChange(r));
          })) : "rule1" === this.pricePlan ? (t && JSON.parse(t).rule1.length && (this.tableData = JSON.parse(t).rule1), (this.tableData || []).forEach(function (r) {
            r.price_plan = {
              monthly: 1,
              quarterly: 3,
              semiannually: 4.8,
              annually: 9,
              biennially: 16.8,
              triennially: 21.6,
              fourly: 0,
              fively: 0,
              sixly: 0,
              sevenly: 0,
              eightly: 0,
              ninely: 0,
              tenly: 0
            }, t && (JSON.parse(t).rule1.length || e.allPlanChange(r));
          })) : "rule2" === this.pricePlan && (t && JSON.parse(t).rule2.length && (this.tableData = JSON.parse(t).rule2), (this.tableData || []).forEach(function (r) {
            r.price_plan = {
              monthly: 1,
              quarterly: 2.7,
              semiannually: 5.1,
              annually: 9.6,
              biennially: 18,
              triennially: 0,
              fourly: 0,
              fively: 0,
              sixly: 0,
              sevenly: 0,
              eightly: 0,
              ninely: 0,
              tenly: 0
            }, t && (JSON.parse(t).rule2.length || e.allPlanChange(r));
          })), this.timer = new Date().getTime();
        },
        setRateNone: function () {
          (this.tableData || []).forEach(function (e) {
            e.price_plan = {
              monthly: "-",
              quarterly: "-",
              semiannually: "-",
              annually: "-",
              biennially: "-",
              triennially: "-",
              fourly: "-",
              fively: "-",
              sixly: "-",
              sevenly: "-",
              eightly: "-",
              ninely: "-",
              tenly: "-"
            };
          }), this.timer = new Date().getTime(), localStorage.setItem("localProRatio", JSON.stringify({
            monthly: "-",
            quarterly: "-",
            semiannually: "-",
            annually: "-",
            biennially: "-",
            triennially: "-",
            fourly: "-",
            fively: "-",
            sixly: "-",
            sevenly: "-",
            eightly: "-",
            ninely: "-",
            tenly: "-"
          }));
        },
        saveEditPlan: function () {
          "nopromo" === this.pricePlan && (this.priceTableData.nopromo = JSON.parse(JSON.stringify(this.tableData))), "year" === this.pricePlan && (this.priceTableData.year = JSON.parse(JSON.stringify(this.tableData))), "large" === this.pricePlan && (this.priceTableData.large = JSON.parse(JSON.stringify(this.tableData))), "rule1" === this.pricePlan && (this.priceTableData.rule1 = JSON.parse(JSON.stringify(this.tableData))), "rule2" === this.pricePlan && (this.priceTableData.rule2 = JSON.parse(JSON.stringify(this.tableData))), localStorage.setItem("priceTableData", JSON.stringify(this.priceTableData));
        },
        monthlySetfeeChange: function (e) {
          "close" !== this.pricePlan && (e.checkedQuarter && (e.currency.qsetupfee = Number(e.currency.msetupfee).toFixed(2)), e.checkedHafe && (e.currency.ssetupfee = Number(e.currency.msetupfee).toFixed(2)), e.checkedYear && (e.currency.asetupfee = Number(e.currency.msetupfee).toFixed(2)), e.checkedTwo && (e.currency.bsetupfee = Number(e.currency.msetupfee).toFixed(2)), e.checkedThree && (e.currency.tsetupfee = Number(e.currency.msetupfee).toFixed(2)), e.checkedFour && (e.currency.foursetupfee = Number(e.currency.msetupfee).toFixed(2)), e.checkedFive && (e.currency.fivesetupfee = Number(e.currency.msetupfee).toFixed(2)), e.checkedSix && (e.currency.sixsetupfee = Number(e.currency.msetupfee).toFixed(2)), e.checkedSeven && (e.currency.sevensetupfee = Number(e.currency.msetupfee).toFixed(2)), e.checkedEight && (e.currency.eightsetupfee = Number(e.currency.msetupfee).toFixed(2)), e.checkedNine && (e.currency.ninesetupfee = Number(e.currency.msetupfee).toFixed(2)), e.checkedTen && (e.currency.tensetupfee = Number(e.currency.msetupfee).toFixed(2))), this.saveEditPlan();
        },
        quarterlySetfeeChange: function (e) {
          "close" !== this.pricePlan && (e.checkedMonth || (e.checkedHafe && (e.currency.ssetupfee = Number(e.currency.qsetupfee).toFixed(2)), e.checkedYear && (e.currency.asetupfee = Number(e.currency.qsetupfee).toFixed(2)), e.checkedTwo && (e.currency.bsetupfee = Number(e.currency.qsetupfee).toFixed(2)), e.checkedThree && (e.currency.tsetupfee = Number(e.currency.qsetupfee).toFixed(2)), e.checkedFour && (e.currency.foursetupfee = Number(e.currency.qsetupfee).toFixed(2)), e.checkedFive && (e.currency.fivesetupfee = Number(e.currency.qsetupfee).toFixed(2)), e.checkedSix && (e.currency.sixsetupfee = Number(e.currency.qsetupfee).toFixed(2)), e.checkedSeven && (e.currency.sevensetupfee = Number(e.currency.qsetupfee).toFixed(2)), e.checkedEight && (e.currency.eightsetupfee = Number(e.currency.qsetupfee).toFixed(2)), e.checkedNine && (e.currency.ninesetupfee = Number(e.currency.qsetupfee).toFixed(2)), e.checkedTen && (e.currency.tensetupfee = Number(e.currency.qsetupfee).toFixed(2)))), this.saveEditPlan();
        },
        semiannuallySetfeeChange: function (e) {
          "close" !== this.pricePlan && (e.checkedMonth || e.checkedQuarter || (e.checkedYear && (e.currency.asetupfee = Number(e.currency.ssetupfee).toFixed(2)), e.checkedTwo && (e.currency.bsetupfee = Number(e.currency.ssetupfee).toFixed(2)), e.checkedThree && (e.currency.tsetupfee = Number(e.currency.ssetupfee).toFixed(2)), e.checkedFour && (e.currency.foursetupfee = Number(e.currency.ssetupfee).toFixed(2)), e.checkedFive && (e.currency.fivesetupfee = Number(e.currency.ssetupfee).toFixed(2)), e.checkedSix && (e.currency.sixsetupfee = Number(e.currency.ssetupfee).toFixed(2)), e.checkedSeven && (e.currency.sevensetupfee = Number(e.currency.ssetupfee).toFixed(2)), e.checkedEight && (e.currency.eightsetupfee = Number(e.currency.ssetupfee).toFixed(2)), e.checkedNine && (e.currency.ninesetupfee = Number(e.currency.ssetupfee).toFixed(2)), e.checkedTen && (e.currency.tensetupfee = Number(e.currency.ssetupfee).toFixed(2)))), this.saveEditPlan();
        },
        annuallySetfeeChange: function (e) {
          "close" !== this.pricePlan && (e.checkedMonth || e.checkedQuarter || e.checkedHafe || (e.checkedTwo && (e.currency.bsetupfee = Number(e.currency.asetupfee).toFixed(2)), e.checkedThree && (e.currency.tsetupfee = Number(e.currency.asetupfee).toFixed(2)), e.checkedFour && (e.currency.foursetupfee = Number(e.currency.asetupfee).toFixed(2)), e.checkedFive && (e.currency.fivesetupfee = Number(e.currency.asetupfee).toFixed(2)), e.checkedSix && (e.currency.sixsetupfee = Number(e.currency.asetupfee).toFixed(2)), e.checkedSeven && (e.currency.sevensetupfee = Number(e.currency.asetupfee).toFixed(2)), e.checkedEight && (e.currency.eightsetupfee = Number(e.currency.asetupfee).toFixed(2)), e.checkedNine && (e.currency.ninesetupfee = Number(e.currency.asetupfee).toFixed(2)), e.checkedTen && (e.currency.tensetupfee = Number(e.currency.asetupfee).toFixed(2)))), this.saveEditPlan();
        },
        bienniallySetfeeChange: function (e) {
          "close" !== this.pricePlan && (e.checkedMonth || e.checkedQuarter || e.checkedHafe || e.checkedYear || (e.checkedThree && (e.currency.tsetupfee = Number(e.currency.bsetupfee).toFixed(2)), e.checkedFour && (e.currency.foursetupfee = Number(e.currency.bsetupfee).toFixed(2)), e.checkedFive && (e.currency.fivesetupfee = Number(e.currency.bsetupfee).toFixed(2)), e.checkedSix && (e.currency.sixsetupfee = Number(e.currency.bsetupfee).toFixed(2)), e.checkedSeven && (e.currency.sevensetupfee = Number(e.currency.bsetupfee).toFixed(2)), e.checkedEight && (e.currency.eightsetupfee = Number(e.currency.bsetupfee).toFixed(2)), e.checkedNine && (e.currency.ninesetupfee = Number(e.currency.bsetupfee).toFixed(2)), e.checkedTen && (e.currency.tensetupfee = Number(e.currency.bsetupfee).toFixed(2)))), this.saveEditPlan();
        },
        trienniallySetfeeChange: function (e) {
          "close" !== this.pricePlan && (e.checkedMonth || e.checkedQuarter || e.checkedHafe || e.checkedYear || e.checkedTwo || (e.checkedFour && (e.currency.foursetupfee = Number(e.currency.tsetupfee).toFixed(2)), e.checkedFive && (e.currency.fivesetupfee = Number(e.currency.tsetupfee).toFixed(2)), e.checkedSix && (e.currency.sixsetupfee = Number(e.currency.tsetupfee).toFixed(2)), e.checkedSeven && (e.currency.sevensetupfee = Number(e.currency.tsetupfee).toFixed(2)), e.checkedEight && (e.currency.eightsetupfee = Number(e.currency.tsetupfee).toFixed(2)), e.checkedNine && (e.currency.ninesetupfee = Number(e.currency.tsetupfee).toFixed(2)), e.checkedTen && (e.currency.tensetupfee = Number(e.currency.tsetupfee).toFixed(2)))), this.saveEditPlan();
        },
        fourlySetfeeChange: function (e) {
          "close" !== this.pricePlan && (e.checkedMonth || e.checkedQuarter || e.checkedHafe || e.checkedYear || e.checkedTwo || e.checkedThree || (e.checkedFive && (e.currency.fivesetupfee = Number(e.currency.foursetupfee).toFixed(2)), e.checkedSix && (e.currency.sixsetupfee = Number(e.currency.foursetupfee).toFixed(2)), e.checkedSeven && (e.currency.sevensetupfee = Number(e.currency.foursetupfee).toFixed(2)), e.checkedEight && (e.currency.eightsetupfee = Number(e.currency.foursetupfee).toFixed(2)), e.checkedNine && (e.currency.ninesetupfee = Number(e.currency.foursetupfee).toFixed(2)), e.checkedTen && (e.currency.tensetupfee = Number(e.currency.foursetupfee).toFixed(2)))), this.saveEditPlan();
        },
        fivelySetfeeChange: function (e) {
          "close" !== this.pricePlan && (e.checkedMonth || e.checkedQuarter || e.checkedHafe || e.checkedYear || e.checkedTwo || e.checkedThree || e.checkedFour || (e.checkedSix && (e.currency.sixsetupfee = Number(e.currency.fivesetupfee).toFixed(2)), e.checkedSeven && (e.currency.sevensetupfee = Number(e.currency.fivesetupfee).toFixed(2)), e.checkedEight && (e.currency.eightsetupfee = Number(e.currency.fivesetupfee).toFixed(2)), e.checkedNine && (e.currency.ninesetupfee = Number(e.currency.fivesetupfee).toFixed(2)), e.checkedTen && (e.currency.tensetupfee = Number(e.currency.fivesetupfee).toFixed(2)))), this.saveEditPlan();
        },
        sixlySetfeeChange: function (e) {
          "close" !== this.pricePlan && (e.checkedMonth || e.checkedQuarter || e.checkedHafe || e.checkedYear || e.checkedTwo || e.checkedThree || e.checkedFour || e.checkedFive || (e.checkedSeven && (e.currency.sevensetupfee = Number(e.currency.sixsetupfee).toFixed(2)), e.checkedEight && (e.currency.eightsetupfee = Number(e.currency.sixsetupfee).toFixed(2)), e.checkedNine && (e.currency.ninesetupfee = Number(e.currency.sixsetupfee).toFixed(2)), e.checkedTen && (e.currency.tensetupfee = Number(e.currency.sixsetupfee).toFixed(2)))), this.saveEditPlan();
        },
        sevenlySetfeeChange: function (e) {
          "close" !== this.pricePlan && (e.checkedMonth || e.checkedQuarter || e.checkedHafe || e.checkedYear || e.checkedTwo || e.checkedThree || e.checkedFour || e.checkedFive || e.checkedSix || (e.checkedEight && (e.currency.eightsetupfee = Number(e.currency.sevensetupfee).toFixed(2)), e.checkedNine && (e.currency.ninesetupfee = Number(e.currency.sevensetupfee).toFixed(2)), e.checkedTen && (e.currency.tensetupfee = Number(e.currency.sevensetupfee).toFixed(2)))), this.saveEditPlan();
        },
        eightlySetfeeChange: function (e) {
          "close" !== this.pricePlan && (e.checkedMonth || e.checkedQuarter || e.checkedHafe || e.checkedYear || e.checkedTwo || e.checkedThree || e.checkedFour || e.checkedFive || e.checkedSix || e.checkedSeven || (e.checkedNine && (e.currency.ninesetupfee = Number(e.currency.eightsetupfee).toFixed(2)), e.checkedTen && (e.currency.tensetupfee = Number(e.currency.eightsetupfee).toFixed(2)))), this.saveEditPlan();
        },
        ninelySetfeeChange: function (e) {
          "close" !== this.pricePlan && (e.checkedMonth || e.checkedQuarter || e.checkedHafe || e.checkedYear || e.checkedTwo || e.checkedThree || e.checkedFour || e.checkedFive || e.checkedSix || e.checkedSeven || e.checkedNine || e.checkedTen && (e.currency.tensetupfee = Number(e.currency.ninesetupfee).toFixed(2))), this.saveEditPlan();
        },
        setPrice: function (e, t) {
          "monthly" !== t && (e.currency.monthly = parseFloat(e.currency[t] / e.price_plan[t] * e.price_plan.monthly).toFixed(2)), "quarterly" !== t && (e.currency.quarterly = parseFloat(e.currency[t] / e.price_plan[t] * e.price_plan.quarterly).toFixed(2)), "semiannually" !== t && (e.currency.semiannually = parseFloat(e.currency[t] / e.price_plan[t] * e.price_plan.semiannually).toFixed(2)), "annually" !== t && (e.currency.annually = parseFloat(e.currency[t] / e.price_plan[t] * e.price_plan.annually).toFixed(2)), "biennially" !== t && (e.currency.biennially = parseFloat(e.currency[t] / e.price_plan[t] * e.price_plan.biennially).toFixed(2)), "triennially" !== t && (e.currency.triennially = parseFloat(e.currency[t] / e.price_plan[t] * e.price_plan.triennially).toFixed(2)), "fourly" !== t && (e.currency.fourly = parseFloat(e.currency[t] / e.price_plan[t] * e.price_plan.fourly).toFixed(2)), "fively" !== t && (e.currency.fively = parseFloat(e.currency[t] / e.price_plan[t] * e.price_plan.fively).toFixed(2)), "sixly" !== t && (e.currency.sixly = parseFloat(e.currency[t] / e.price_plan[t] * e.price_plan.sixly).toFixed(2)), "sevenly" !== t && (e.currency.sevenly = parseFloat(e.currency[t] / e.price_plan[t] * e.price_plan.sevenly).toFixed(2)), "eightly" !== t && (e.currency.eightly = parseFloat(e.currency[t] / e.price_plan[t] * e.price_plan.eightly).toFixed(2)), "ninely" !== t && (e.currency.ninely = parseFloat(e.currency[t] / e.price_plan[t] * e.price_plan.ninely).toFixed(2)), "tenly" !== t && (e.currency.tenly = parseFloat(e.currency[t] / e.price_plan[t] * e.price_plan.tenly).toFixed(2));
        },
        monthlyPriceChange: function (e) {
          "close" !== this.pricePlan && this.setPrice(e, "monthly"), this.saveEditPlan();
        },
        quarterlyPriceChange: function (e) {
          "close" !== this.pricePlan && (e.checkedMonth ? e.price_plan.quarterly = e.currency.quarterly / (e.currency.monthly / e.price_plan.monthly) : this.setPrice(e, "quarterly")), this.saveEditPlan();
        },
        semiannuallyPriceChange: function (e) {
          "close" !== this.pricePlan && (e.checkedMonth || e.checkedQuarter ? (e.checkedMonth && (e.price_plan.semiannually = e.currency.semiannually / (e.currency.monthly / e.price_plan.monthly)), !e.checkedMonth && e.checkedQuarter && (e.price_plan.semiannually = e.currency.semiannually / (e.currency.quarterly / e.price_plan.quarterly))) : this.setPrice(e, "semiannually")), this.saveEditPlan();
        },
        annuallyPriceChange: function (e) {
          "close" !== this.pricePlan && (e.checkedMonth || e.checkedQuarter || e.checkedHafe ? (e.checkedMonth && (e.price_plan.annually = e.currency.annually / (e.currency.monthly / e.price_plan.monthly)), !e.checkedMonth && e.checkedQuarter && (e.price_plan.annually = e.currency.annually / (e.currency.quarterly / e.price_plan.quarterly)), e.checkedMonth || e.checkedQuarter || !e.checkedHafe || (e.price_plan.annually = e.currency.annually / (e.currency.semiannually / e.price_plan.semiannually))) : this.setPrice(e, "annually")), this.saveEditPlan();
        },
        bienniallyPriceChange: function (e) {
          "close" !== this.pricePlan && (e.checkedMonth || e.checkedQuarter || e.checkedHafe || e.checkedYear ? (e.checkedMonth && (e.price_plan.biennially = e.currency.biennially / (e.currency.monthly / e.price_plan.monthly)), !e.checkedMonth && e.checkedQuarter && (e.price_plan.biennially = e.currency.biennially / (e.currency.quarterly / e.price_plan.quarterly)), e.checkedMonth || e.checkedQuarter || !e.checkedHafe || (e.price_plan.biennially = e.currency.biennially / (e.currency.semiannually / e.price_plan.semiannually)), e.checkedMonth || e.checkedQuarter || e.checkedHafe || !e.checkedYear || (e.price_plan.biennially = e.currency.biennially / (e.currency.annually / e.price_plan.annually))) : this.setPrice(e, "biennially")), this.saveEditPlan();
        },
        trienniallyPriceChange: function (e) {
          "close" !== this.pricePlan && (e.checkedMonth || e.checkedQuarter || e.checkedHafe || e.checkedYear || e.checkedTwo ? (e.checkedMonth && (e.price_plan.triennially = e.currency.triennially / (e.currency.monthly / e.price_plan.monthly)), !e.checkedMonth && e.checkedQuarter && (e.price_plan.triennially = e.currency.triennially / (e.currency.quarterly / e.price_plan.quarterly)), e.checkedMonth || e.checkedQuarter || !e.checkedHafe || (e.price_plan.triennially = e.currency.triennially / (e.currency.semiannually / e.price_plan.semiannually)), e.checkedMonth || e.checkedQuarter || e.checkedHafe || !e.checkedYear || (e.price_plan.triennially = e.currency.triennially / (e.currency.annually / e.price_plan.annually)), e.checkedMonth || e.checkedQuarter || e.checkedHafe || e.checkedYear || !e.checkedTwo || (e.price_plan.triennially = e.currency.triennially / (e.currency.biennially / e.price_plan.biennially))) : this.setPrice(e, "triennially")), this.saveEditPlan();
        },
        fourlyPriceChange: function (e) {
          "close" !== this.pricePlan && (e.checkedMonth || e.checkedQuarter || e.checkedHafe || e.checkedYear || e.checkedTwo || e.checkedThree ? (e.checkedMonth && (e.price_plan.fourly = e.currency.fourly / (e.currency.monthly / e.price_plan.monthly)), !e.checkedMonth && e.checkedQuarter && (e.price_plan.fourly = e.currency.fourly / (e.currency.quarterly / e.price_plan.quarterly)), e.checkedMonth || e.checkedQuarter || !e.checkedHafe || (e.price_plan.fourly = e.currency.fourly / (e.currency.semiannually / e.price_plan.semiannually)), e.checkedMonth || e.checkedQuarter || e.checkedHafe || !e.checkedYear || (e.price_plan.fourly = e.currency.fourly / (e.currency.annually / e.price_plan.annually)), e.checkedMonth || e.checkedQuarter || e.checkedHafe || e.checkedYear || !e.checkedTwo || (e.price_plan.fourly = e.currency.fourly / (e.currency.biennially / e.price_plan.biennially)), e.checkedMonth || e.checkedQuarter || e.checkedHafe || e.checkedYear || e.checkedTwo || !e.checkedThree || (e.price_plan.fourly = e.currency.fourly / (e.currency.triennially / e.price_plan.triennially))) : this.setPrice(e, "fourly")), this.saveEditPlan();
        },
        fivelyPriceChange: function (e) {
          "close" !== this.pricePlan && (e.checkedMonth || e.checkedQuarter || e.checkedHafe || e.checkedYear || e.checkedTwo || e.checkedThree || e.checkedFour ? (e.checkedMonth && (e.price_plan.fively = e.currency.fively / (e.currency.monthly / e.price_plan.monthly)), !e.checkedMonth && e.checkedQuarter && (e.price_plan.fively = e.currency.fively / (e.currency.quarterly / e.price_plan.quarterly)), e.checkedMonth || e.checkedQuarter || !e.checkedHafe || (e.price_plan.fively = e.currency.fively / (e.currency.semiannually / e.price_plan.semiannually)), e.checkedMonth || e.checkedQuarter || e.checkedHafe || !e.checkedYear || (e.price_plan.fively = e.currency.fively / (e.currency.annually / e.price_plan.annually)), e.checkedMonth || e.checkedQuarter || e.checkedHafe || e.checkedYear || !e.checkedTwo || (e.price_plan.fively = e.currency.fively / (e.currency.biennially / e.price_plan.biennially)), e.checkedMonth || e.checkedQuarter || e.checkedHafe || e.checkedYear || e.checkedTwo || !e.checkedThree || (e.price_plan.fively = e.currency.fively / (e.currency.triennially / e.price_plan.triennially)), e.checkedMonth || e.checkedQuarter || e.checkedHafe || e.checkedYear || e.checkedTwo || e.checkedThree || !e.checkedFour || (e.price_plan.fively = e.currency.fively / (e.currency.fourly / e.price_plan.fourly))) : this.setPrice(e, "fively")), this.saveEditPlan();
        },
        sixlyPriceChange: function (e) {
          "close" !== this.pricePlan && (e.checkedMonth || e.checkedQuarter || e.checkedHafe || e.checkedYear || e.checkedTwo || e.checkedThree || e.checkedFour || e.checkedFive ? (e.checkedMonth && (e.price_plan.sixly = e.currency.sixly / (e.currency.monthly / e.price_plan.monthly)), !e.checkedMonth && e.checkedQuarter && (e.price_plan.sixly = e.currency.sixly / (e.currency.quarterly / e.price_plan.quarterly)), e.checkedMonth || e.checkedQuarter || !e.checkedHafe || (e.price_plan.sixly = e.currency.sixly / (e.currency.semiannually / e.price_plan.semiannually)), e.checkedMonth || e.checkedQuarter || e.checkedHafe || !e.checkedYear || (e.price_plan.sixly = e.currency.sixly / (e.currency.annually / e.price_plan.annually)), e.checkedMonth || e.checkedQuarter || e.checkedHafe || e.checkedYear || !e.checkedTwo || (e.price_plan.sixly = e.currency.sixly / (e.currency.biennially / e.price_plan.biennially)), e.checkedMonth || e.checkedQuarter || e.checkedHafe || e.checkedYear || e.checkedTwo || !e.checkedThree || (e.price_plan.sixly = e.currency.sixly / (e.currency.triennially / e.price_plan.triennially)), e.checkedMonth || e.checkedQuarter || e.checkedHafe || e.checkedYear || e.checkedTwo || e.checkedThree || !e.checkedFour || (e.price_plan.sixly = e.currency.sixly / (e.currency.fourly / e.price_plan.fourly)), e.checkedMonth || e.checkedQuarter || e.checkedHafe || e.checkedYear || e.checkedTwo || e.checkedThree || e.checkedFour || !e.checkedFive || (e.price_plan.sixly = e.currency.sixly / (e.currency.fively / e.price_plan.fively))) : this.setPrice(e, "sixly")), this.saveEditPlan();
        },
        sevenlyPriceChange: function (e) {
          "close" !== this.pricePlan && (e.checkedMonth || e.checkedQuarter || e.checkedHafe || e.checkedYear || e.checkedTwo || e.checkedThree || e.checkedFour || e.checkedFive || e.checkedSix ? (e.checkedMonth && (e.price_plan.sevenly = e.currency.sevenly / (e.currency.monthly / e.price_plan.monthly)), !e.checkedMonth && e.checkedQuarter && (e.price_plan.sevenly = e.currency.sevenly / (e.currency.quarterly / e.price_plan.quarterly)), e.checkedMonth || e.checkedQuarter || !e.checkedHafe || (e.price_plan.sevenly = e.currency.sevenly / (e.currency.semiannually / e.price_plan.semiannually)), e.checkedMonth || e.checkedQuarter || e.checkedHafe || !e.checkedYear || (e.price_plan.sevenly = e.currency.sevenly / (e.currency.annually / e.price_plan.annually)), e.checkedMonth || e.checkedQuarter || e.checkedHafe || e.checkedYear || !e.checkedTwo || (e.price_plan.sevenly = e.currency.sevenly / (e.currency.biennially / e.price_plan.biennially)), e.checkedMonth || e.checkedQuarter || e.checkedHafe || e.checkedYear || e.checkedTwo || !e.checkedThree || (e.price_plan.sevenly = e.currency.sevenly / (e.currency.triennially / e.price_plan.triennially)), e.checkedMonth || e.checkedQuarter || e.checkedHafe || e.checkedYear || e.checkedTwo || e.checkedThree || !e.checkedFour || (e.price_plan.sevenly = e.currency.sevenly / (e.currency.fourly / e.price_plan.fourly)), e.checkedMonth || e.checkedQuarter || e.checkedHafe || e.checkedYear || e.checkedTwo || e.checkedThree || e.checkedFour || !e.checkedFive || (e.price_plan.sevenly = e.currency.sevenly / (e.currency.fively / e.price_plan.fively)), e.checkedMonth || e.checkedQuarter || e.checkedHafe || e.checkedYear || e.checkedTwo || e.checkedThree || e.checkedFour || e.checkedFive || !e.checkedSix || (e.price_plan.sevenly = e.currency.sevenly / (e.currency.sixly / e.price_plan.sixly))) : this.setPrice(e, "sevenly")), this.saveEditPlan();
        },
        eightlyPriceChange: function (e) {
          "close" !== this.pricePlan && (e.checkedMonth || e.checkedQuarter || e.checkedHafe || e.checkedYear || e.checkedTwo || e.checkedThree || e.checkedFour || e.checkedFive || e.checkedSix || e.checkedSeven ? (e.checkedMonth && (e.price_plan.eightly = e.currency.eightly / (e.currency.monthly / e.price_plan.monthly)), !e.checkedMonth && e.checkedQuarter && (e.price_plan.eightly = e.currency.eightly / (e.currency.quarterly / e.price_plan.quarterly)), e.checkedMonth || e.checkedQuarter || !e.checkedHafe || (e.price_plan.eightly = e.currency.eightly / (e.currency.semiannually / e.price_plan.semiannually)), e.checkedMonth || e.checkedQuarter || e.checkedHafe || !e.checkedYear || (e.price_plan.eightly = e.currency.eightly / (e.currency.annually / e.price_plan.annually)), e.checkedMonth || e.checkedQuarter || e.checkedHafe || e.checkedYear || !e.checkedTwo || (e.price_plan.eightly = e.currency.eightly / (e.currency.biennially / e.price_plan.biennially)), e.checkedMonth || e.checkedQuarter || e.checkedHafe || e.checkedYear || e.checkedTwo || !e.checkedThree || (e.price_plan.eightly = e.currency.eightly / (e.currency.triennially / e.price_plan.triennially)), e.checkedMonth || e.checkedQuarter || e.checkedHafe || e.checkedYear || e.checkedTwo || e.checkedThree || !e.checkedFour || (e.price_plan.eightly = e.currency.eightly / (e.currency.fourly / e.price_plan.fourly)), e.checkedMonth || e.checkedQuarter || e.checkedHafe || e.checkedYear || e.checkedTwo || e.checkedThree || e.checkedFour || !e.checkedFive || (e.price_plan.eightly = e.currency.eightly / (e.currency.fively / e.price_plan.fively)), e.checkedMonth || e.checkedQuarter || e.checkedHafe || e.checkedYear || e.checkedTwo || e.checkedThree || e.checkedFour || e.checkedFive || !e.checkedSix || (e.price_plan.eightly = e.currency.eightly / (e.currency.sixly / e.price_plan.sixly)), e.checkedMonth || e.checkedQuarter || e.checkedHafe || e.checkedYear || e.checkedTwo || e.checkedThree || e.checkedFour || e.checkedFive || e.checkedSix || !e.checkedSeven || (e.price_plan.eightly = e.currency.eightly / (e.currency.sevenly / e.price_plan.sevenly))) : this.setPrice(e, "eightly")), this.saveEditPlan();
        },
        ninelyPriceChange: function (e) {
          "close" !== this.pricePlan && (e.checkedMonth || e.checkedQuarter || e.checkedHafe || e.checkedYear || e.checkedTwo || e.checkedThree || e.checkedFour || e.checkedFive || e.checkedSix || e.checkedSeven || e.checkedEight || !e.checkedNine ? (e.checkedMonth && (e.price_plan.ninely = e.currency.ninely / (e.currency.monthly / e.price_plan.monthly)), !e.checkedMonth && e.checkedQuarter && (e.price_plan.ninely = e.currency.ninely / (e.currency.quarterly / e.price_plan.quarterly)), e.checkedMonth || e.checkedQuarter || !e.checkedHafe || (e.price_plan.ninely = e.currency.ninely / (e.currency.semiannually / e.price_plan.semiannually)), e.checkedMonth || e.checkedQuarter || e.checkedHafe || !e.checkedYear || (e.price_plan.ninely = e.currency.ninely / (e.currency.annually / e.price_plan.annually)), e.checkedMonth || e.checkedQuarter || e.checkedHafe || e.checkedYear || !e.checkedTwo || (e.price_plan.ninely = e.currency.ninely / (e.currency.biennially / e.price_plan.biennially)), e.checkedMonth || e.checkedQuarter || e.checkedHafe || e.checkedYear || e.checkedTwo || !e.checkedThree || (e.price_plan.ninely = e.currency.ninely / (e.currency.triennially / e.price_plan.triennially)), e.checkedMonth || e.checkedQuarter || e.checkedHafe || e.checkedYear || e.checkedTwo || e.checkedThree || !e.checkedFour || (e.price_plan.ninely = e.currency.ninely / (e.currency.fourly / e.price_plan.fourly)), e.checkedMonth || e.checkedQuarter || e.checkedHafe || e.checkedYear || e.checkedTwo || e.checkedThree || e.checkedFour || !e.checkedFive || (e.price_plan.ninely = e.currency.ninely / (e.currency.fively / e.price_plan.fively)), e.checkedMonth || e.checkedQuarter || e.checkedHafe || e.checkedYear || e.checkedTwo || e.checkedThree || e.checkedFour || e.checkedFive || !e.checkedSix || (e.price_plan.ninely = e.currency.ninely / (e.currency.sixly / e.price_plan.sixly)), e.checkedMonth || e.checkedQuarter || e.checkedHafe || e.checkedYear || e.checkedTwo || e.checkedThree || e.checkedFour || e.checkedFive || e.checkedSix || !e.checkedSeven || (e.price_plan.ninely = e.currency.ninely / (e.currency.sevenly / e.price_plan.sevenly)), e.checkedMonth || e.checkedQuarter || e.checkedHafe || e.checkedYear || e.checkedTwo || e.checkedThree || e.checkedFour || e.checkedFive || e.checkedSix || e.checkedSeven || !e.checkedEight || (e.price_plan.ninely = e.currency.ninely / (e.currency.eightly / e.price_plan.eightly))) : this.setPrice(e, "ninely")), this.saveEditPlan();
        },
        monthlyPlanChange: function (e) {
          e.checkedMonth && this.setPrice(e, "monthly");
        },
        quarterlyPlanChange: function (e) {
          !e.checkedMonth && e.checkedQuarter && this.setPrice(e, "quarterly");
        },
        semiannuallyPlanChange: function (e) {
          e.checkedMonth || e.checkedQuarter || !e.checkedHafe || this.setPrice(e, "semiannually");
        },
        annuallyPlanChange: function (e) {
          e.checkedMonth || e.checkedQuarter || e.checkedHafe || !e.checkedYear || this.setPrice(e, "annually");
        },
        bienniallyPlanChange: function (e) {
          e.checkedMonth || e.checkedQuarter || e.checkedHafe || e.checkedYear || !e.checkedTwo || this.setPrice(e, "biennially");
        },
        trienniallyPlanChange: function (e) {
          e.checkedMonth || e.checkedQuarter || e.checkedHafe || e.checkedYear || e.checkedTwo || !e.checkedThree || this.setPrice(e, "triennially");
        },
        fourlyPlanChange: function (e) {
          e.checkedMonth || e.checkedQuarter || e.checkedHafe || e.checkedYear || e.checkedTwo || e.checkedThree || !e.checkedFour || this.setPrice(e, "fourly");
        },
        fivelyPlanChange: function (e) {
          e.checkedMonth || e.checkedQuarter || e.checkedHafe || e.checkedYear || e.checkedTwo || e.checkedThree || e.checkedFour || !e.checkedFive || this.setPrice(e, "fively");
        },
        sixlyPlanChange: function (e) {
          e.checkedMonth || e.checkedQuarter || e.checkedHafe || e.checkedYear || e.checkedTwo || e.checkedThree || e.checkedFour || e.checkedFive || !e.checkedSix || this.setPrice(e, "sixly");
        },
        sevenlyPlanChange: function (e) {
          e.checkedMonth || e.checkedQuarter || e.checkedHafe || e.checkedYear || e.checkedTwo || e.checkedThree || e.checkedFour || e.checkedFive || e.checkedSix || !e.checkedSeven || this.setPrice(e, "sevenly");
        },
        eightlyPlanChange: function (e) {
          e.checkedMonth || e.checkedQuarter || e.checkedHafe || e.checkedYear || e.checkedTwo || e.checkedThree || e.checkedFour || e.checkedFive || e.checkedSix || e.checkedSeven || !e.checkedEight || this.setPrice(e, "eightly");
        },
        ninelyPlanChange: function (e) {
          e.checkedMonth || e.checkedQuarter || e.checkedHafe || e.checkedYear || e.checkedTwo || e.checkedThree || e.checkedFour || e.checkedFive || e.checkedSix || e.checkedSeven || e.checkedEight || !e.checkedNine || this.setPrice(e, "ninely");
        },
        tenlyPlanChange: function (e) {},
        allPlanChange: function (e) {
          this.monthlyPlanChange(e), this.quarterlyPlanChange(e), this.semiannuallyPlanChange(e), this.annuallyPlanChange(e), this.bienniallyPlanChange(e), this.trienniallyPlanChange(e), this.fourlyPlanChange(e), this.fivelyPlanChange(e), this.sixlyPlanChange(e), this.sevenlyPlanChange(e), this.eightlyPlanChange(e), this.ninelyPlanChange(e), this.tenlyPlanChange(e);
        },
        resetPrice: function () {
          (this.tableData || []).forEach(function (e) {
            e.currency.msetupfee = parseFloat(0).toFixed(2), e.currency.qsetupfee = parseFloat(0).toFixed(2), e.currency.ssetupfee = parseFloat(0).toFixed(2), e.currency.asetupfee = parseFloat(0).toFixed(2), e.currency.bsetupfee = parseFloat(0).toFixed(2), e.currency.tsetupfee = parseFloat(0).toFixed(2), e.currency.foursetupfee = parseFloat(0).toFixed(2), e.currency.fivesetupfee = parseFloat(0).toFixed(2), e.currency.sixsetupfee = parseFloat(0).toFixed(2), e.currency.sevensetupfee = parseFloat(0).toFixed(2), e.currency.eightsetupfee = parseFloat(0).toFixed(2), e.currency.ninesetupfee = parseFloat(0).toFixed(2), e.currency.tensetupfee = parseFloat(0).toFixed(2), e.currency.monthly = parseFloat(0).toFixed(2), e.currency.quarterly = parseFloat(0).toFixed(2), e.currency.semiannually = parseFloat(0).toFixed(2), e.currency.annually = parseFloat(0).toFixed(2), e.currency.biennially = parseFloat(0).toFixed(2), e.currency.triennially = parseFloat(0).toFixed(2), e.currency.fourly = parseFloat(0).toFixed(2), e.currency.fively = parseFloat(0).toFixed(2), e.currency.sixly = parseFloat(0).toFixed(2), e.currency.sevenly = parseFloat(0).toFixed(2), e.currency.eightly = parseFloat(0).toFixed(2), e.currency.ninely = parseFloat(0).toFixed(2), e.currency.tenly = parseFloat(0).toFixed(2);
          }), this.timer = new Date().getTime();
        },
