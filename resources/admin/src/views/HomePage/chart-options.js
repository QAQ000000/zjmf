        chartOption: function () {
          try {
            this.tradeChart = this.$echarts.init(document.getElementById("tradeChartBox")), this.tradeChart.setOption({
              backgroundColor: "#fff",
              color: ["#3275FB", "#3fbf70", "#047dfc"],
              grid: {
                top: "100",
                right: "40",
                left: "60",
                bottom: "40"
              },
              tooltip: {
                trigger: "axis"
              },
              legend: {
                top: 20,
                left: "10%",
                itemHeight: 7,
                textStyle: {
                  color: "#7c7c7c"
                },
                data: [this.$lang.sum_yuan, this.$lang.order_every, this.$lang.last_month_order_every]
              },
              xAxis: [{
                type: "category",
                color: "#59588D",
                name: "8月",
                nameLocation: "start",
                nameTextStyle: {
                  color: "#000",
                  padding: [40, 0, 0, 120]
                },
                data: [],
                axisLabel: {
                  margin: 10,
                  color: "#999",
                  textStyle: {
                    fontSize: 12
                  }
                },
                axisLine: {
                  lineStyle: {
                    color: "#f5f4f8"
                  }
                },
                axisTick: {
                  show: !1
                }
              }],
              yAxis: [{
                name: this.$lang.yuan,
                nameTextStyle: {
                  padding: [0, 20, 0, 0]
                },
                axisLabel: {
                  color: "#999",
                  textStyle: {
                    fontSize: 12
                  }
                },
                axisLine: {
                  show: !1
                },
                axisTick: {
                  show: !1
                },
                splitLine: {
                  lineStyle: {
                    color: "#f5f4f8"
                  }
                }
              }, {
                name: this.$lang.every,
                nameTextStyle: {
                  padding: [0, 0, 0, 30]
                },
                axisLabel: {
                  color: "#999",
                  textStyle: {
                    fontSize: 12
                  }
                },
                axisLine: {
                  show: !1
                },
                axisTick: {
                  show: !1
                },
                splitLine: {
                  lineStyle: {
                    color: "#f5f4f8"
                  }
                }
              }],
              series: [{
                type: "bar",
                name: this.$lang.sum_yuan,
                data: [],
                barWidth: "16px",
                itemStyle: {
                  normal: {
                    color: "#047dfc",
                    barBorderRadius: [3, 3, 0, 0]
                  }
                },
                label: {
                  normal: {
                    show: !1,
                    fontSize: 16,
                    fontWeight: "bold",
                    color: "#333",
                    position: "top"
                  }
                }
              }, {
                data: [],
                type: "line",
                yAxisIndex: 1,
                smooth: !0,
                name: this.$lang.order_every,
                symbol: "none",
                lineStyle: {
                  color: "#3275FB",
                  shadowColor: "rgba(0, 0, 0, 0.3)",
                  shadowBlur: 15,
                  shadowOffsetY: 20
                }
              }, {
                data: [],
                type: "line",
                yAxisIndex: 1,
                smooth: !0,
                name: this.$lang.last_month_order_every,
                symbol: "none",
                lineStyle: {
                  type: "dotted",
                  color: "rgba(74, 195, 120, 1)",
                  shadowColor: "rgba(0, 0, 0, 0.3)",
                  shadowBlur: 15,
                  shadowOffsetY: 20
                }
              }]
            });
          } catch (t) {}
          try {
            this.monthRankChart = this.$echarts.init(document.getElementById("monthRankChartBox")), this.monthRankChart.setOption({
              color: ["#2ec7c9", "#b6a2de", "#5ab1ef", "#ffb980", "#d87a80"],
              legend: {
                orient: "vertical",
                right: "2%",
                top: "middle",
                icon: "circle",
                itemWidth: 9,
                itemHeight: 9,
                textStyle: {
                  color: "#999999"
                }
              },
              tooltip: {
                trigger: "item",
                formatter: "{a} <br/>{b} : {c} ({d}%)"
              },
              series: [{
                name: this.$lang.sales_the_month,
                type: "pie",
                radius: ["15%", "70%"],
                center: ["30%", "50%"],
                roseType: "radius",
                label: {
                  show: !1,
                  formatter: "{b}: {c}元"
                },
                labelLine: {
                  show: !0,
                  length: 5,
                  length2: 15
                },
                data: [{
                  value: 25,
                  name: "rose1"
                }, {
                  value: 20,
                  name: "rose2"
                }, {
                  value: 15,
                  name: "rose3"
                }, {
                  value: 10,
                  name: "rose4"
                }, {
                  value: 8,
                  name: "rose5"
                }]
              }]
            }, !0);
          } catch (t) {}
          try {
            this.monthStaffRankChart = this.$echarts.init(document.getElementById("monthStaffRankChartBox")), this.monthStaffRankChart.setOption({
              color: ["#2ec7c9", "#b6a2de", "#5ab1ef", "#ffb980", "#d87a80"],
              legend: {
                orient: "vertical",
                right: "2%",
                top: "middle",
                icon: "circle",
                itemWidth: 9,
                itemHeight: 9,
                textStyle: {
                  color: "#999999"
                }
              },
              tooltip: {
                trigger: "item",
                formatter: "{a} <br/>{b} : {c} ({d}%)"
              },
              series: [{
                name: this.$lang.staff_sales_ranking,
                type: "pie",
                radius: ["15%", "70%"],
                center: ["40%", "50%"],
                roseType: "radius",
                label: {
                  show: !1,
                  formatter: "{b}: {c}元"
                },
                labelLine: {
                  show: !0,
                  length: 5,
                  length2: 15
                },
                data: [{
                  value: 25,
                  name: "rose1"
                }, {
                  value: 20,
                  name: "rose2"
                }, {
                  value: 15,
                  name: "rose3"
                }, {
                  value: 10,
                  name: "rose4"
                }, {
                  value: 8,
                  name: "rose5"
                }]
              }]
            }, !0);
          } catch (t) {}
        },
