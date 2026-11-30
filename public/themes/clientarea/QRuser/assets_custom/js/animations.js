/**
 * QRuser主题动画增强脚本
 * 提供流畅的用户交互动画效果
 */

$(document).ready(function() {
    // 初始化动画
    initAnimations();
    
    // 返回顶部按钮动画
    initBackToTop();
    
    // 页面加载动画
    initPageLoadAnimations();
    
    // 表单动画
    initFormAnimations();
    
    // 卡片动画
    initCardAnimations();
    
    // 侧边栏动画
    initSidebarAnimations();
    
    // 模态框动画
    initModalAnimations();
    
    // 通知动画
    initNotificationAnimations();
});

/**
 * 初始化基础动画
 */
function initAnimations() {
    // 为新加载的元素添加动画类
    const observer = new IntersectionObserver((entries) => {
        entries.forEach(entry => {
            if (entry.isIntersecting) {
                entry.target.classList.add('animate-fade-in-up');
                observer.unobserve(entry.target);
            }
        });
    }, {
        threshold: 0.1
    });
    
    // 观察所有卡片元素
    document.querySelectorAll('.card, .ticket-item, .product-wrap-box').forEach(el => {
        observer.observe(el);
    });
}

/**
 * 返回顶部按钮动画
 */
function initBackToTop() {
    const backToTopBtn = $('.pls-back2top');
    
    if (backToTopBtn.length) {
        $(window).scroll(function() {
            if ($(this).scrollTop() > 300) {
                backToTopBtn.addClass('show');
            } else {
                backToTopBtn.removeClass('show');
            }
        });
        
        backToTopBtn.click(function(e) {
            e.preventDefault();
            $('html, body').animate({
                scrollTop: 0
            }, 800, 'easeInOutCubic');
        });
    }
}

/**
 * 页面加载动画
 */
function initPageLoadAnimations() {
    // 页面加载完成后的动画序列
    setTimeout(() => {
        $('.card').each(function(index) {
            $(this).css('animation-delay', (index * 0.1) + 's');
            $(this).addClass('animate-fade-in-up');
        });
    }, 100);
    
    // 侧边栏菜单项动画
    $('#sidebar-menu ul li').each(function(index) {
        $(this).css('animation-delay', (index * 0.05) + 's');
        $(this).addClass('animate-slide-in-left');
    });
}

/**
 * 表单动画
 */
function initFormAnimations() {
    // 输入框焦点动画
    $('.form-control').on('focus', function() {
        $(this).parent().addClass('focused');
        $(this).addClass('animate-pulse');
        setTimeout(() => {
            $(this).removeClass('animate-pulse');
        }, 300);
    });
    
    $('.form-control').on('blur', function() {
        if (!$(this).val()) {
            $(this).parent().removeClass('focused');
        }
    });
    
    // 表单提交动画
    $('form').on('submit', function() {
        const submitBtn = $(this).find('button[type="submit"]');
        if (submitBtn.length) {
            submitBtn.addClass('loading');
            submitBtn.prop('disabled', true);
        }
    });
    
    // 表单验证错误动画
    $('.form-control').on('invalid', function() {
        $(this).addClass('animate-shake');
        setTimeout(() => {
            $(this).removeClass('animate-shake');
        }, 500);
    });
}

/**
 * 卡片动画
 */
function initCardAnimations() {
    // 卡片悬停效果
    $('.card').hover(
        function() {
            $(this).addClass('animate-pulse');
        },
        function() {
            $(this).removeClass('animate-pulse');
        }
    );
    
    // 产品卡片点击动画
    $('.product-wrap-box').on('click', function() {
        $(this).addClass('animate-scale-in');
        setTimeout(() => {
            $(this).removeClass('animate-scale-in');
        }, 300);
    });
    
    // 工单项目动画
    $('.ticket-item').on('mouseenter', function() {
        $(this).find('.ticket-status').addClass('animate-bounce');
    }).on('mouseleave', function() {
        $(this).find('.ticket-status').removeClass('animate-bounce');
    });
}

/**
 * 侧边栏动画
 */
function initSidebarAnimations() {
    // 菜单项点击动画
    $('#sidebar-menu a').on('click', function() {
        $(this).addClass('animate-pulse');
        setTimeout(() => {
            $(this).removeClass('animate-pulse');
        }, 300);
    });
    
    // 子菜单展开动画
    $('#sidebar-menu .has-arrow').on('click', function() {
        const submenu = $(this).next('.sub-menu');
        if (submenu.length) {
            submenu.slideToggle(300, 'easeInOutCubic');
        }
    });
    
    // 侧边栏折叠动画
    $('.vertical-collpsed').on('transitionend', function() {
        $(this).find('.card').addClass('animate-fade-in');
    });
}

/**
 * 模态框动画
 */
function initModalAnimations() {
    // 模态框显示动画
    $('.modal').on('show.bs.modal', function() {
        $(this).find('.modal-content').addClass('animate-scale-in');
    });
    
    // 模态框隐藏动画
    $('.modal').on('hide.bs.modal', function() {
        $(this).find('.modal-content').removeClass('animate-scale-in');
    });
    
    // 模态框按钮动画
    $('.modal .btn').on('click', function() {
        $(this).addClass('animate-pulse');
        setTimeout(() => {
            $(this).removeClass('animate-pulse');
        }, 300);
    });
}

/**
 * 通知动画
 */
function initNotificationAnimations() {
    // 警告框动画
    $('.app-expense-alert').addClass('animate-slide-in-right');
    
    // 状态标签动画
    $('.status').each(function(index) {
        $(this).css('animation-delay', (index * 0.1) + 's');
        $(this).addClass('animate-fade-in-up');
    });
    
    // 成功/错误消息动画
    $('.alert').addClass('animate-fade-in-up');
}

/**
 * 添加页面切换动画
 */
function addPageTransition() {
    $('a[href]:not([href^="#"]):not([href^="javascript:"]):not([target="_blank"])').on('click', function(e) {
        const href = $(this).attr('href');
        if (href && href !== '#') {
            e.preventDefault();
            $('body').addClass('page-transition');
            setTimeout(() => {
                window.location.href = href;
            }, 300);
        }
    });
}

/**
 * 表格行动画
 */
function initTableAnimations() {
    $('.table tbody tr').each(function(index) {
        $(this).css('animation-delay', (index * 0.05) + 's');
        $(this).addClass('animate-fade-in');
    });
    
    // 表格行悬停动画
    $('.table tbody tr').hover(
        function() {
            $(this).addClass('animate-pulse');
        },
        function() {
            $(this).removeClass('animate-pulse');
        }
    );
}

/**
 * 按钮点击波纹效果
 */
function addRippleEffect() {
    $('.btn').on('click', function(e) {
        const btn = $(this);
        const ripple = $('<span class="ripple"></span>');
        
        const rect = this.getBoundingClientRect();
        const size = Math.max(rect.width, rect.height);
        const x = e.clientX - rect.left - size / 2;
        const y = e.clientY - rect.top - size / 2;
        
        ripple.css({
            width: size,
            height: size,
            left: x,
            top: y
        });
        
        btn.append(ripple);
        
        setTimeout(() => {
            ripple.remove();
        }, 600);
    });
}

/**
 * 滚动动画
 */
function initScrollAnimations() {
    $(window).on('scroll', function() {
        const scrollTop = $(this).scrollTop();
        
        // 视差效果
        $('.parallax').css('transform', `translateY(${scrollTop * 0.5}px)`);
        
        // 导航栏背景透明度
        const navbar = $('#page-topbar');
        if (scrollTop > 50) {
            navbar.addClass('scrolled');
        } else {
            navbar.removeClass('scrolled');
        }
    });
}

/**
 * 加载状态动画
 */
function showLoadingAnimation(element) {
    $(element).addClass('loading');
}

function hideLoadingAnimation(element) {
    $(element).removeClass('loading');
}

/**
 * 成功动画
 */
function showSuccessAnimation(element) {
    $(element).addClass('animate-bounce');
    setTimeout(() => {
        $(element).removeClass('animate-bounce');
    }, 600);
}

/**
 * 错误动画
 */
function showErrorAnimation(element) {
    $(element).addClass('animate-shake');
    setTimeout(() => {
        $(element).removeClass('animate-shake');
    }, 500);
}

/**
 * 自定义缓动函数
 */
$.easing.easeInOutCubic = function(x, t, b, c, d) {
    if ((t /= d / 2) < 1) return c / 2 * t * t * t + b;
    return c / 2 * ((t -= 2) * t * t + 2) + b;
};

// 导出函数供全局使用
window.QRAnimations = {
    showLoading: showLoadingAnimation,
    hideLoading: hideLoadingAnimation,
    showSuccess: showSuccessAnimation,
    showError: showErrorAnimation,
    addPageTransition: addPageTransition,
    initTableAnimations: initTableAnimations,
    addRippleEffect: addRippleEffect
};

// 初始化所有动画
$(document).ready(function() {
    addRippleEffect();
    initScrollAnimations();
    addPageTransition();
    
    // 延迟初始化表格动画
    setTimeout(() => {
        initTableAnimations();
    }, 500);
});