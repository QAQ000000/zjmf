        changeOne: function (e, t) {
          var r = this.tableData.filter(function (e) {
            return e.id === t.id;
          });
          this.$set(r[0], "checkedOne", e);
        },
        changeMonth: function (e, t) {
          var r = this.tableData.filter(function (e) {
            return e.id === t.id;
          });
          this.$set(r[0], "checkedMonth", e), e && "close" !== this.pricePlan && (this.changeQuarter(e, t), this.changeHafe(e, t), this.changeYear(e, t), this.changeTwo(e, t), this.changeThree(e, t), this.changeFour(e, t), this.changeFive(e, t), this.changeSix(e, t), this.changeSeven(e, t), this.changeEight(e, t), this.changeNine(e, t), this.changeTen(e, t));
        },
        changeQuarter: function (e, t) {
          var r = this.tableData.filter(function (e) {
            return e.id === t.id;
          });
          this.$set(r[0], "checkedQuarter", e), e && "close" !== this.pricePlan && !t.checkedMonth && (this.changeHafe(e, t), this.changeYear(e, t), this.changeTwo(e, t), this.changeThree(e, t), this.changeFour(e, t), this.changeFive(e, t), this.changeSix(e, t), this.changeSeven(e, t), this.changeEight(e, t), this.changeNine(e, t), this.changeTen(e, t));
        },
        changeHafe: function (e, t) {
          var r = this.tableData.filter(function (e) {
            return e.id === t.id;
          });
          this.$set(r[0], "checkedHafe", e), !e || "close" === this.pricePlan || t.checkedMonth || t.checkedQuarter || (this.changeYear(e, t), this.changeTwo(e, t), this.changeThree(e, t), this.changeFour(e, t), this.changeFive(e, t), this.changeSix(e, t), this.changeSeven(e, t), this.changeEight(e, t), this.changeNine(e, t), this.changeTen(e, t));
        },
        changeYear: function (e, t) {
          var r = this.tableData.filter(function (e) {
            return e.id === t.id;
          });
          this.$set(r[0], "checkedYear", e), !e || "close" === this.pricePlan || t.checkedMonth || t.checkedQuarter || t.checkedHafe || (this.changeTwo(e, t), this.changeThree(e, t), this.changeFour(e, t), this.changeFive(e, t), this.changeSix(e, t), this.changeSeven(e, t), this.changeEight(e, t), this.changeNine(e, t), this.changeTen(e, t));
        },
        changeTwo: function (e, t) {
          var r = this.tableData.filter(function (e) {
            return e.id === t.id;
          });
          this.$set(r[0], "checkedTwo", e), !e || "close" === this.pricePlan || t.checkedMonth || t.checkedQuarter || t.checkedHafe || t.checkedYear || (this.changeThree(e, t), this.changeFour(e, t), this.changeFive(e, t), this.changeSix(e, t), this.changeSeven(e, t), this.changeEight(e, t), this.changeNine(e, t), this.changeTen(e, t));
        },
        changeThree: function (e, t) {
          var r = this.tableData.filter(function (e) {
            return e.id === t.id;
          });
          this.$set(r[0], "checkedThree", e), !e || "close" === this.pricePlan || t.checkedMonth || t.checkedQuarter || t.checkedHafe || t.checkedYear || t.checkedTwo || (this.changeFour(e, t), this.changeFive(e, t), this.changeSix(e, t), this.changeSeven(e, t), this.changeEight(e, t), this.changeNine(e, t), this.changeTen(e, t));
        },
        changeFour: function (e, t) {
          var r = this.tableData.filter(function (e) {
            return e.id === t.id;
          });
          this.$set(r[0], "checkedFour", e), !e || "close" === this.pricePlan || t.checkedMonth || t.checkedQuarter || t.checkedHafe || t.checkedYear || t.checkedTwo || t.checkedThree || (this.changeFive(e, t), this.changeSix(e, t), this.changeSeven(e, t), this.changeEight(e, t), this.changeNine(e, t), this.changeTen(e, t));
        },
        changeFive: function (e, t) {
          var r = this.tableData.filter(function (e) {
            return e.id === t.id;
          });
          this.$set(r[0], "checkedFive", e), !e || "close" === this.pricePlan || t.checkedMonth || t.checkedQuarter || t.checkedHafe || t.checkedYear || t.checkedTwo || t.checkedThree || t.checkedFour || (this.changeSix(e, t), this.changeSeven(e, t), this.changeEight(e, t), this.changeNine(e, t), this.changeTen(e, t));
        },
        changeSix: function (e, t) {
          var r = this.tableData.filter(function (e) {
            return e.id === t.id;
          });
          this.$set(r[0], "checkedSix", e), !e || "close" === this.pricePlan || t.checkedMonth || t.checkedQuarter || t.checkedHafe || t.checkedYear || t.checkedTwo || t.checkedThree || t.checkedFour || t.checkedFive || (this.changeSeven(e, t), this.changeEight(e, t), this.changeNine(e, t), this.changeTen(e, t));
        },
        changeSeven: function (e, t) {
          var r = this.tableData.filter(function (e) {
            return e.id === t.id;
          });
          this.$set(r[0], "checkedSeven", e), !e || "close" === this.pricePlan || t.checkedMonth || t.checkedQuarter || t.checkedHafe || t.checkedYear || t.checkedTwo || t.checkedThree || t.checkedFour || t.checkedFive || t.checkedSix || (this.changeEight(e, t), this.changeNine(e, t), this.changeTen(e, t));
        },
        changeEight: function (e, t) {
          var r = this.tableData.filter(function (e) {
            return e.id === t.id;
          });
          this.$set(r[0], "checkedEight", e), !e || "close" === this.pricePlan || t.checkedMonth || t.checkedQuarter || t.checkedHafe || t.checkedYear || t.checkedTwo || t.checkedThree || t.checkedFour || t.checkedFive || t.checkedSix || t.checkedSeven || (this.changeNine(e, t), this.changeTen(e, t));
        },
        changeNine: function (e, t) {
          var r = this.tableData.filter(function (e) {
            return e.id === t.id;
          });
          this.$set(r[0], "checkedNine", e), !e || "close" === this.pricePlan || t.checkedMonth || t.checkedQuarter || t.checkedHafe || t.checkedYear || t.checkedTwo || t.checkedThree || t.checkedFour || t.checkedFive || t.checkedSix || t.checkedSeven || t.checkedEight || this.changeTen(e, t);
        },
        changeTen: function (e, t) {
          var r = this.tableData.filter(function (e) {
            return e.id === t.id;
          });
          this.$set(r[0], "checkedTen", e);
        },
        changeDay: function (e, t) {
          var r = this.tableData.filter(function (e) {
            return e.id === t.id;
          });
          this.$set(r[0], "checkedDay", e);
        },
        changeHour: function (e, t) {
          var r = this.tableData.filter(function (e) {
            return e.id === t.id;
          });
          this.$set(r[0], "checkedHour", e);
        },
