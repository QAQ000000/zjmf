/*!
* Distpicker v1.0.4
* https://github.com/fengyuanchen/distpicker
*
* Copyright (c) 2014-2016 Fengyuan Chen
* Released under the MIT license
*
* Date: 2016-06-01T15:05:52.606Z
*/
(function(factory) {
    if (typeof define === 'function' && define.amd) {
        define(['jquery', 'ChineseDistricts'], factory);
    } else if (typeof exports === 'object') {
        factory(require('jquery'), require('ChineseDistricts'));
    } else {
        factory(jQuery, ChineseDistricts);
    }
})(function($, ChineseDistricts) {
    'use strict';
    if (typeof ChineseDistricts === 'undefined') {
        throw new Error('The file "distpicker.data.js" must be included first!');
    }
    var NAMESPACE = 'distpicker';
    var EVENT_CLICK = 'click.' + NAMESPACE;
    var PROVINCE = 'province';
    var CIRY = 'city';
    var DISTRICT = 'district';
    function Distpicker(element, options) {
        this.$element = $(element);
        this.options = $.extend({},
            Distpicker.DEFAULTS, $.isPlainObject(options) && options);
        this.placeholders = $.extend({},
            Distpicker.DEFAULTS);
        this.active = false;
        this.init();
    }
    Distpicker.prototype = {
        constructor: Distpicker,
        init: function() {
            var options = this.options;
            var $select = this.$element.find('.select-skin');
            var length = $select.length;
            var data = {};
            $select.each(function() {
                $.extend(data, $(this).data());
            });
            $.each([PROVINCE, CIRY, DISTRICT], $.proxy(function(i, type) {
                    if (data[type]) {
                        options[type] = data[type];
                        this['$' + type] = $select.filter('[data-' + type + ']');
                    } else {
                        this['$' + type] = length > i ? $select.eq(i) : null;
                    }
                },
                this));
            this.bind();
            this.reset();
            this.active = true;
        },
        bind: function() {
            if (this.$province) {
                this.$province.on(EVENT_CLICK,'a', (this._clickProvince = $.proxy(function() {
                        this.output(CIRY);
                        this.output(DISTRICT);
                    },
                    this)));
            }
            if (this.$city) {
                this.$city.on(EVENT_CLICK,'a', (this._clickCity = $.proxy(function() {
                        this.output(DISTRICT);
                        },
                    this)));
            }
        },
        unbind: function() {
            if (this.$province) {
                this.$province.off(EVENT_CLICK, this._clickProvince);
            }
            if (this.$city) {
                this.$city.off(EVENT_CHANGE, this._clickCity);
            }
        },
        output: function(type,resetDefault) {
            var options = this.options;
            var placeholders = this.placeholders;
            var $select = this['$' + type];
            var districts = {};
            var data = [];
            var code;
            var matched;
            var value;
            if (!$select || !$select.length) {
                return;
            }
            value = resetDefault?resetDefault[type]:options[type];
            code = (type === PROVINCE ? 86 : type === CIRY ? this.$province && this.$province.find('a.selected').data('code') : type === DISTRICT ? this.$city && this.$city.find('a.selected').data('code') : code);
            districts = $.isNumeric(code) ? ChineseDistricts[code] : null;
            if ($.isPlainObject(districts)) {
                $.each(districts,
                    function(code, address) {
                        var selected = address === value;
                        if (selected) {
                            matched = true;
                        }
                        data.push({
                            code: code,
                            address: address,
                            selected: selected
                        });
                    });
            }
            if (!matched) {
                if (data.length && (options.autoSelect || options.autoselect)) {
                    data[0].selected = true;
                }
                if (!this.active && value) {
                    placeholders[type] = value;
                }
            }
            if (options.placeholder) {
                data.unshift({
                    code: '',
                    address: placeholders[type],
                    selected: false
                });
            }
            $select.find('input[type=text]').val(value);
            $select.find('.select-pull ul').html(this.getList(data));
        },
        getList: function(data) {
            var list = [];
            $.each(data,
                function(i, n) {
                    list.push('<li><a href="javascript:;" ' + ' data-value="' + (n.address && n.code ? n.address: '') + '"' + ' data-code="' + (n.code || '') + '"' + (n.selected ? ' class="selected"': '') + '>' + (n.address || '') + '</a></li>');
                });
            return list.join('');
        },
        reset: function(deep,value) {
            if (!deep) {
                this.output(PROVINCE,value);
                this.output(CIRY,value);
                this.output(DISTRICT,value);
            } else if (this.$province) {
                this.$province.find('input[type=text]').val( this.$province.find('li').eq(0).children().text());
                this.$province.find('li').eq(0).find('a').trigger(EVENT_CLICK);
            }
        },
        destroy: function() {
            this.unbind();
            this.$element.removeData(NAMESPACE);
        }
    };
    Distpicker.DEFAULTS = {
        autoSelect: true,
        placeholder: true,
        province: '请选择省份',
        city: '请选择市',
        district: '请选择区'
    };
    Distpicker.setDefaults = function(options) {
        $.extend(Distpicker.DEFAULTS, options);
    };
    Distpicker.other = $.fn.distpicker;
    $.fn.distpicker = function(option) {
        var args = [].slice.call(arguments, 1);
        return this.each(function() {
            var $this = $(this);
            var data = $this.data(NAMESPACE);
            var options;
            var fn;
            if (!data) {
                if (/destroy/.test(option)) {
                    return;
                }
                options = $.extend({},
                    $this.data(), $.isPlainObject(option) && option);
                $this.data(NAMESPACE, (data = new Distpicker(this, options)));
            }
            if (typeof option === 'string' && $.isFunction(fn = data[option])) {
                fn.apply(data, args);
            }
        });
    };
    $.fn.distpicker.Constructor = Distpicker;
    $.fn.distpicker.setDefaults = Distpicker.setDefaults;
    $.fn.distpicker.noConflict = function() {
        $.fn.distpicker = Distpicker.other;
        return this;
    };
    $(function() {
        $('[data-toggle="distpicker"]').distpicker();
    });
});
