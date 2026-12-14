        changeOne: function (enabled, currencyRow) {
          var matchingRows = this.tableData.filter(function (row) {
            return row.id === currencyRow.id;
          });
          this.$set(matchingRows[0], "checkedOne", enabled);
        },
        changeMonth: function (enabled, currencyRow) {
          var matchingRows = this.tableData.filter(function (row) {
            return row.id === currencyRow.id;
          });
          this.$set(matchingRows[0], "checkedMonth", enabled), enabled && "close" !== this.pricePlan && (this.changeQuarter(enabled, currencyRow), this.changeHafe(enabled, currencyRow), this.changeYear(enabled, currencyRow), this.changeTwo(enabled, currencyRow), this.changeThree(enabled, currencyRow), this.changeFour(enabled, currencyRow), this.changeFive(enabled, currencyRow), this.changeSix(enabled, currencyRow), this.changeSeven(enabled, currencyRow), this.changeEight(enabled, currencyRow), this.changeNine(enabled, currencyRow), this.changeTen(enabled, currencyRow));
        },
        changeQuarter: function (enabled, currencyRow) {
          var matchingRows = this.tableData.filter(function (row) {
            return row.id === currencyRow.id;
          });
          this.$set(matchingRows[0], "checkedQuarter", enabled), enabled && "close" !== this.pricePlan && !currencyRow.checkedMonth && (this.changeHafe(enabled, currencyRow), this.changeYear(enabled, currencyRow), this.changeTwo(enabled, currencyRow), this.changeThree(enabled, currencyRow), this.changeFour(enabled, currencyRow), this.changeFive(enabled, currencyRow), this.changeSix(enabled, currencyRow), this.changeSeven(enabled, currencyRow), this.changeEight(enabled, currencyRow), this.changeNine(enabled, currencyRow), this.changeTen(enabled, currencyRow));
        },
        changeHafe: function (enabled, currencyRow) {
          var matchingRows = this.tableData.filter(function (row) {
            return row.id === currencyRow.id;
          });
          this.$set(matchingRows[0], "checkedHafe", enabled), !enabled || "close" === this.pricePlan || currencyRow.checkedMonth || currencyRow.checkedQuarter || (this.changeYear(enabled, currencyRow), this.changeTwo(enabled, currencyRow), this.changeThree(enabled, currencyRow), this.changeFour(enabled, currencyRow), this.changeFive(enabled, currencyRow), this.changeSix(enabled, currencyRow), this.changeSeven(enabled, currencyRow), this.changeEight(enabled, currencyRow), this.changeNine(enabled, currencyRow), this.changeTen(enabled, currencyRow));
        },
        changeYear: function (enabled, currencyRow) {
          var matchingRows = this.tableData.filter(function (row) {
            return row.id === currencyRow.id;
          });
          this.$set(matchingRows[0], "checkedYear", enabled), !enabled || "close" === this.pricePlan || currencyRow.checkedMonth || currencyRow.checkedQuarter || currencyRow.checkedHafe || (this.changeTwo(enabled, currencyRow), this.changeThree(enabled, currencyRow), this.changeFour(enabled, currencyRow), this.changeFive(enabled, currencyRow), this.changeSix(enabled, currencyRow), this.changeSeven(enabled, currencyRow), this.changeEight(enabled, currencyRow), this.changeNine(enabled, currencyRow), this.changeTen(enabled, currencyRow));
        },
        changeTwo: function (enabled, currencyRow) {
          var matchingRows = this.tableData.filter(function (row) {
            return row.id === currencyRow.id;
          });
          this.$set(matchingRows[0], "checkedTwo", enabled), !enabled || "close" === this.pricePlan || currencyRow.checkedMonth || currencyRow.checkedQuarter || currencyRow.checkedHafe || currencyRow.checkedYear || (this.changeThree(enabled, currencyRow), this.changeFour(enabled, currencyRow), this.changeFive(enabled, currencyRow), this.changeSix(enabled, currencyRow), this.changeSeven(enabled, currencyRow), this.changeEight(enabled, currencyRow), this.changeNine(enabled, currencyRow), this.changeTen(enabled, currencyRow));
        },
        changeThree: function (enabled, currencyRow) {
          var matchingRows = this.tableData.filter(function (row) {
            return row.id === currencyRow.id;
          });
          this.$set(matchingRows[0], "checkedThree", enabled), !enabled || "close" === this.pricePlan || currencyRow.checkedMonth || currencyRow.checkedQuarter || currencyRow.checkedHafe || currencyRow.checkedYear || currencyRow.checkedTwo || (this.changeFour(enabled, currencyRow), this.changeFive(enabled, currencyRow), this.changeSix(enabled, currencyRow), this.changeSeven(enabled, currencyRow), this.changeEight(enabled, currencyRow), this.changeNine(enabled, currencyRow), this.changeTen(enabled, currencyRow));
        },
        changeFour: function (enabled, currencyRow) {
          var matchingRows = this.tableData.filter(function (row) {
            return row.id === currencyRow.id;
          });
          this.$set(matchingRows[0], "checkedFour", enabled), !enabled || "close" === this.pricePlan || currencyRow.checkedMonth || currencyRow.checkedQuarter || currencyRow.checkedHafe || currencyRow.checkedYear || currencyRow.checkedTwo || currencyRow.checkedThree || (this.changeFive(enabled, currencyRow), this.changeSix(enabled, currencyRow), this.changeSeven(enabled, currencyRow), this.changeEight(enabled, currencyRow), this.changeNine(enabled, currencyRow), this.changeTen(enabled, currencyRow));
        },
        changeFive: function (enabled, currencyRow) {
          var matchingRows = this.tableData.filter(function (row) {
            return row.id === currencyRow.id;
          });
          this.$set(matchingRows[0], "checkedFive", enabled), !enabled || "close" === this.pricePlan || currencyRow.checkedMonth || currencyRow.checkedQuarter || currencyRow.checkedHafe || currencyRow.checkedYear || currencyRow.checkedTwo || currencyRow.checkedThree || currencyRow.checkedFour || (this.changeSix(enabled, currencyRow), this.changeSeven(enabled, currencyRow), this.changeEight(enabled, currencyRow), this.changeNine(enabled, currencyRow), this.changeTen(enabled, currencyRow));
        },
        changeSix: function (enabled, currencyRow) {
          var matchingRows = this.tableData.filter(function (row) {
            return row.id === currencyRow.id;
          });
          this.$set(matchingRows[0], "checkedSix", enabled), !enabled || "close" === this.pricePlan || currencyRow.checkedMonth || currencyRow.checkedQuarter || currencyRow.checkedHafe || currencyRow.checkedYear || currencyRow.checkedTwo || currencyRow.checkedThree || currencyRow.checkedFour || currencyRow.checkedFive || (this.changeSeven(enabled, currencyRow), this.changeEight(enabled, currencyRow), this.changeNine(enabled, currencyRow), this.changeTen(enabled, currencyRow));
        },
        changeSeven: function (enabled, currencyRow) {
          var matchingRows = this.tableData.filter(function (row) {
            return row.id === currencyRow.id;
          });
          this.$set(matchingRows[0], "checkedSeven", enabled), !enabled || "close" === this.pricePlan || currencyRow.checkedMonth || currencyRow.checkedQuarter || currencyRow.checkedHafe || currencyRow.checkedYear || currencyRow.checkedTwo || currencyRow.checkedThree || currencyRow.checkedFour || currencyRow.checkedFive || currencyRow.checkedSix || (this.changeEight(enabled, currencyRow), this.changeNine(enabled, currencyRow), this.changeTen(enabled, currencyRow));
        },
        changeEight: function (enabled, currencyRow) {
          var matchingRows = this.tableData.filter(function (row) {
            return row.id === currencyRow.id;
          });
          this.$set(matchingRows[0], "checkedEight", enabled), !enabled || "close" === this.pricePlan || currencyRow.checkedMonth || currencyRow.checkedQuarter || currencyRow.checkedHafe || currencyRow.checkedYear || currencyRow.checkedTwo || currencyRow.checkedThree || currencyRow.checkedFour || currencyRow.checkedFive || currencyRow.checkedSix || currencyRow.checkedSeven || (this.changeNine(enabled, currencyRow), this.changeTen(enabled, currencyRow));
        },
        changeNine: function (enabled, currencyRow) {
          var matchingRows = this.tableData.filter(function (row) {
            return row.id === currencyRow.id;
          });
          this.$set(matchingRows[0], "checkedNine", enabled), !enabled || "close" === this.pricePlan || currencyRow.checkedMonth || currencyRow.checkedQuarter || currencyRow.checkedHafe || currencyRow.checkedYear || currencyRow.checkedTwo || currencyRow.checkedThree || currencyRow.checkedFour || currencyRow.checkedFive || currencyRow.checkedSix || currencyRow.checkedSeven || currencyRow.checkedEight || this.changeTen(enabled, currencyRow);
        },
        changeTen: function (enabled, currencyRow) {
          var matchingRows = this.tableData.filter(function (row) {
            return row.id === currencyRow.id;
          });
          this.$set(matchingRows[0], "checkedTen", enabled);
        },
        changeDay: function (enabled, currencyRow) {
          var matchingRows = this.tableData.filter(function (row) {
            return row.id === currencyRow.id;
          });
          this.$set(matchingRows[0], "checkedDay", enabled);
        },
        changeHour: function (enabled, currencyRow) {
          var matchingRows = this.tableData.filter(function (row) {
            return row.id === currencyRow.id;
          });
          this.$set(matchingRows[0], "checkedHour", enabled);
        },
