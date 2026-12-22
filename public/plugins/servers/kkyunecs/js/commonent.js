(function () {
    /* 下拉框 */
    function Drag(elem, opt) {
        this.$element = $(elem);
        this.$dragProcess = null;
        this.$dragBtn = null;
        this.dragBtn_width = 0;
        this.min = $(elem).data('min') || Drag.DEFAULTS.min;
        this.max = $(elem).data('max') || Drag.DEFAULTS.max;
        this.unit = $(elem).data('unit') || Drag.DEFAULTS.unit;
        this.value = $(elem).data('value') || Drag.DEFAULTS.value;
        this.step = $(elem).data('step') || Drag.DEFAULTS.step;
        this.limit = $(elem).data('limit') || Drag.DEFAULTS.limit;
        this.multiple = $(elem).attr('data-multiple') || Drag.DEFAULTS.multiple;
        this.originX = 0;
        this.flag = false;
        this.$numInput = null;
        this.isMobile = false;
        this.options = $.extend({}, Drag.DEFAULTS, $.isPlainObject(opt) && opt);
        this.init();
    }
    Drag.init = function (elem, opt) {
        var elemArr = $(elem);
        for(var i=0;i<elemArr.length;i++){
            elemArr[i].drag = new Drag(elemArr[i], opt);
        }
    };

    Drag.prototype = {
        init:function () {
            var drag_html = '  <div class="drag-item">\n' +
                '                                                    <span class="drag-max">'+ this.max + this.unit +'</span>\n' +
                '                                                    <div class="drag-process">\n' +
                '                                                        <div class="drag-btn"></div>\n' +
                '                                                    </div>\n' +
                '                                                </div>\n' +
                '                                                <div class="drag-value">\n' +
                '                                                    <input type="number" class="drag-input" value="'+ (this.min === this.max ? this.max : this.value) +'" '+ (this.max == this.limit || this.max == this.min? 'disabled' : '') +'>\n' +
                '                                                    <span class="drag-unit">'+ this.unit +'</span>\n' +
                '                                                </div>';
            this.$element.html(drag_html);
            this.$drag = this.$element.find('.drag-item');
            this.$dragProcess = this.$element.find('.drag-process');
            this.$dragBtn = this.$dragProcess.find('.drag-btn');
            this.dragBtn_width = this.$dragProcess.find('.drag-btn').width();
            this.$numInput = this.$element.find('.drag-input');
            this.countX();
            this.bind()
        },

        countValue: function(x) {
            var percent = x /(this.$drag.width() - this.dragBtn_width);
            percent = percent > (1 - (this.step / (this.max - this.min))/2) ? 1 : percent;
            var step = parseInt(percent * (this.max - this.min));
            if(this.multiple!=='false'){
                var step_new = parseInt(step / this.step) * this.step;
            }else{
                var step_new = Math.ceil((step - this.limit) / this.step) * this.step + this.limit;
            }
            this.value = step_new + this.min;
            if (this.limit != null) {
                if (this.value < this.limit) {
                    this.value = this.limit;
                }
            }

            if (this.max != null) {
                if (this.value > this.max) {
                    this.value = this.max;
                }
            }

            this.countX();
            this.$numInput.val(this.value);
        },

        countX: function() {
            var percent = this.min === this.max ? 1 :(this.value - this.min) / (this.max - this.min)
            this.$dragProcess.width(((this.$drag.width()  - this.dragBtn_width) * percent) + this.dragBtn_width)
        },

        rangeLimit: function(x) {
            var value = this.dragBtn_width
            if(this.limit){
                var minX =  (this.limit/(this.max - this.min)) * (this.$drag.width()  - this.dragBtn_width)
            }else{
                var minX =  0
            }

            if(x > minX && x < this.$drag.width() - this.dragBtn_width){
                value = x
            } else if (x < minX){
                value = minX
            }else if(x >= (this.$drag.width() - this.dragBtn_width)){
                value = this.$drag.width() - this.dragBtn_width
            }
            return value
        },

        setEvent: function() {
            this.isMobile = /Android|webOS|iPhone|iPod|BlackBerry/i.test(navigator.userAgent)
            var EVENT = {
                start: "mousedown",
                move: "mousemove",
                end: "mouseup",
                click: "click"
            }
            if (this.isMobile) {
                EVENT = {
                    start: "touchstart",
                    move: "touchmove",
                    end: "touchend",
                    click: "touchstart"
                }
            }

            return EVENT
        },

        bind: function () {
            var that = this;
            var event = this.setEvent();
            var isMouseEvent = false;
            this.$dragBtn.on(event.start,function (e) {
                that.originX = that.isMobile?e.originalEvent.touches[0].clientX:e.clientX;
                var left = that.$dragProcess.width();
                that.$dragBtn.addClass('active')
                that.flag = true;
                isMouseEvent = false;
                $(document).on(event.move,function (e) {
                    if(!that.flag) return false
                    var moveX = (that.isMobile?e.originalEvent.touches[0].clientX:e.clientX) - that.originX - that.dragBtn_width
                    that.countValue(that.rangeLimit(moveX + left))
                })

                $(document).on(event.end,function (e) {
                    if(!that.flag) return false
                    that.flag = false;
                    isMouseEvent = true;
                    var left = that.$element.offset().left
                    that.countValue(that.rangeLimit((that.isMobile?e.originalEvent.touches[0].clientX - left:e.clientX - left)))
                    that.$dragBtn.removeClass('active')
                    that.options.change && that.options.change.call(that,that.value);
                    return false;
                })
            });
            this.$drag.on(event.click,function (e) {
                var left = that.$element.offset().left
                that.countValue(that.rangeLimit((that.isMobile?e.originalEvent.touches[0].clientX - left:e.clientX - left)))
                !isMouseEvent && that.options.change && that.options.change.call(that,that.value);
                isMouseEvent = false
            });

            this.$numInput.on('blur',function () {
                if($(this).val()) {
                    if (that.limit == null) {
                        if(parseFloat($(this).val()) >= that.min && parseFloat($(this).val()) <= that.max){
                            if(this.multiple === 'true' || this.multiple === true ){
                                that.value = Math.round(parseFloat($(this).val()) / that.step) * that.step;
                            }else{
                                that.value = Math.ceil(parseFloat($(this).val() - that.limit) / that.step) * that.step + that.limit;
                            }
                            $(this).val(that.value)
                            that.countX()
                        }else if(parseFloat($(this).val()) < that.min){
                            that.value = that.min;
                            that.countX()
                            $(this).val(that.min)
                        }else if(parseFloat($(this).val()) > that.max){
                            that.value = that.max;
                            that.countX()
                            $(this).val(that.max)
                        }
                    } else {
                        if(parseFloat($(this).val()) >= that.limit && parseFloat($(this).val()) <= that.max){
                            if(this.multiple === 'true' || this.multiple === true ){
                                that.value = Math.round(parseFloat($(this).val()) / that.step) * that.step;
                            }else{
                                that.value = Math.ceil(parseFloat($(this).val() - that.limit) / that.step) * that.step + that.limit;
                            }
                            $(this).val(that.value)
                            that.countX()
                        }else if(parseFloat($(this).val()) < that.limit){
                            that.value = that.limit;
                            that.countX()
                            $(this).val(that.limit)
                        }else if(parseFloat($(this).val()) > that.max){
                            that.value = that.max;
                            that.countX()
                            $(this).val(that.max)
                        }
                    }
                    that.options.change && that.options.change.call(that,that.value);
                }

            })
        },

        off: function () {
            var event = this.setEvent()
            this.$dragBtn.off(event.start);
            $(document).off(event.move).off(event.end);
            this.$element.off('click');
            this.$numInput.off('blur');
        },

        rebind: function () {
            this.off()
            this.bind()
        },
    };
    Drag.DEFAULTS = {
        max: 100,
        min: 0,
        unit: '%',
        value: 0,
        step: 1,
        limit: null,
        change: null,
        multiple:true
    };
    window.Drag = Drag;

    var elemArr = [], i = 0;;
    /* 计数器 */
    function NumInput(elem, opt) {
        this.elem = elem;
        this.$element = $(elem);
        this.min = parseInt($(elem).data('min')) || NumInput.DEFAULTS.min;
        this.max = parseInt($(elem).data('max')) || NumInput.DEFAULTS.max;
        this.step = parseInt($(elem).data('step')) || NumInput.DEFAULTS.step;
        this.value = parseInt($(elem).data('value')) || NumInput.DEFAULTS.value;
        this.multiple = $(elem).data('multiple') || NumInput.DEFAULTS.multiple;
        this.startValue = parseInt($(elem).data('startValue')) || NumInput.DEFAULTS.startValue;
        this.$descBtn = null;
        this.$inscBtn = null;
        this.$numInput = null;
        this.options = $.extend({}, NumInput.DEFAULTS, $.isPlainObject(opt) && opt);
        this.btn1 = $(this.options.btn1);
        this.btn2 = $(this.options.btn2);
        this.init();
    }

    NumInput.init = function (elem, opt) {
        if ($(elem).length === 1) {
            elemArr[i] = new NumInput(elem, opt);
            i++;
        } else if ($(elem).length > 1) {
            for(var j = 0 ;j < $(elem).length ; i++){
                elemArr[j] = new NumInput(elemArr[j], opt);
            }
        }
    };

    NumInput.refresh = function (idVal) {
        // 兼容单个计数器刷新
        if(idVal !== undefined){
            let index = 0
            elemArr.forEach((ele,eindex) => {
                if(ele.$element[0].id === idVal){
                    index = eindex//拿到最新的下标
                }
            });
            elemArr[index].refreshConfig()
            elemArr[index].value = elemArr[index].value;
            var v = elemArr[index].min > elemArr[index].value ? elemArr[index].min : (elemArr[index].max < elemArr[index].value ? elemArr[index].max : elemArr[index].value)
            elemArr[index].rangeLimit(v);
            elemArr[index].$numInput.val(v);
        }else{
            for(var i=0;i<elemArr.length;i++){
                elemArr[i].refreshConfig()
                elemArr[i].value = elemArr[i].value;
                var v = elemArr[i].min > elemArr[i].value ? elemArr[i].min : (elemArr[i].max < elemArr[i].value ? elemArr[i].max : elemArr[i].value)
                elemArr[i].rangeLimit(v);
                elemArr[i].$numInput.val(v);
            }
        }
    }

    NumInput.prototype = {
        init:function () {
            if (this.value < this.min) {
                this.value = this.min
            }
            var html = '<input type="number" class="number-input" value="'+ (this.min === this.max ? this.min : this.value) +'" ' + '/>\n' +
                '                                                <div class="number-btn">\n' +
                (this.btn1.length ? '' :  '                                                    <button type="button" class="btn-decrease" '+ (this.min >= this.value || this.min === this.max  ? 'disabled': '') +'>-</button>\n') +
                (this.btn2.length ? '' : '                                                    <button type="button" class="btn-increase" '+ (this.max <= this.value || this.min === this.max ? 'disabled': '') +'>+</button>\n') +
                '                                                </div>';
            this.$element.append(html);
            this.$descBtn = this.btn1.length ? this.btn1 : this.$element.find('.btn-decrease');
            this.$inscBtn = this.btn2.length ? this.btn2 : this.$element.find('.btn-increase');
            this.$numInput = this.$element.find('.number-input');
            this.bind()
        },
        refreshConfig: function() {
            this.min = parseInt(this.$element.attr('data-min')) || NumInput.DEFAULTS.min;
            this.max = parseInt(this.$element.attr('data-max')) || NumInput.DEFAULTS.max;
            this.step = parseInt(this.$element.attr('data-step')) || NumInput.DEFAULTS.step;
            this.value = parseInt(this.$element.attr('data-value')) || NumInput.DEFAULTS.value;
            this.multiple = this.$element.attr('data-multiple') || NumInput.DEFAULTS.multiple;
            this.startValue = parseInt(this.$element.attr('data-startValue')) || NumInput.DEFAULTS.startValue;
        },
        rangeLimit: function(v) {
            var value = '';
            this.refreshConfig();
            if(this.multiple!=='false'){
                v = Math.ceil(v / this.step) * this.step;
            }else{
                if(this.startValue){
                    v = Math.ceil((v-this.startValue) / this.step) * this.step + this.startValue;
                }else{
                    v = Math.ceil((v-this.min) / this.step) * this.step + this.min;
                }
            }
            this.$descBtn.attr('disabled',false)
            this.$inscBtn.attr('disabled',false)
            if (this.max != null) {
                if(v > this.min && v < this.max){
                    value = v;
                }
                if (v <= this.min){
                    value = this.min
                    this.$descBtn.attr('disabled',true)
                }
                if(v >= this.max){
                    value = this.max
                    this.$inscBtn.attr('disabled',true)
                }
            } else {
                if(v > this.min){
                    value = v
                    this.$descBtn.attr('disabled',false)
                    this.$inscBtn.attr('disabled',false)
                } else if (v <= this.min){
                    value = this.min
                    this.$descBtn.attr('disabled',true)
                }
            }

            this.options.change && this.options.change.call(this,value);
            return value
        },

        bind: function () {
            var t = this;
            this.$descBtn.click(function () {
                t.value = t.rangeLimit(t.value - t.step)
                t.$numInput.val(t.value)
            });
            this.$inscBtn.click(function () {
                t.value = t.rangeLimit(t.value + t.step)
                t.$numInput.val(t.value)
            });
            this.$numInput.blur(function () {
                t.value = t.rangeLimit(parseInt($(this).val()))
                t.$numInput.val(t.value)
            });
        }
    };

    NumInput.DEFAULTS = {
        max: null,
        min: 0,
        step: 1,
        value: 0,
        change:null,
        multiple:true,
        startValue:null
    };
    window.NumInput = NumInput;
})();
