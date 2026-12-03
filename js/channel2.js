/* Channel 2 editor - backport of BitView's js/my_profile_new.js (module arrows, inline edit forms, themes and live preview) */
window.jQuery && jQuery.ajaxSetup({ headers: { "X-CST": window.vl_cst } });
function _gel(id) {
    return document.getElementById(id);
}

function addclass(div,newclass) {
    var div = _gel(div);
    div.classList.add(newclass);
}
function removeclass(div,newclass) {
    var div = _gel(div);
    div.classList.remove(newclass);
}
function bv_move_up(c_module) {
        var next = jQuery("#user_" + c_module + ".inner-box").prev().attr('id');
        if (next == "user_profile" || next == "side_column_image") {
            var next = undefined;
        }
        if (next != undefined) {
        var side = jQuery("#user_" + c_module + ".inner-box").parent().attr('id');
        var url = "/a/profile_new/move_module_updown?module="+ c_module +"&direction=up&side="+side+"&info="+next;
        var xhr = new XMLHttpRequest();
        xhr.open('GET', url, true);
        xhr.setRequestHeader('X-CST', window.vl_cst);

        xhr.onload = function() {
            if (xhr.status >= 200 && xhr.status < 400) {
            } else {
                // BÅ‚Ä…d
                alert("Bad response from server.");
            }
        };

        xhr.onerror = function() {
            // BÅ‚Ä…d sieciowy
            alert("Bad response from server.");
        };

        xhr.send();
        jQuery("#user_" + c_module + ".inner-box").css('opacity', '0.5');
        jQuery("#" + next + ".inner-box").css('opacity', '0.5');
        var h1 = jQuery("#user_" + c_module + ".inner-box").outerHeight(true);
        var h2 = jQuery("#" + next + ".inner-box").outerHeight(true);
        jQuery("#user_" + c_module + ".inner-box").animate({ bottom: '+='+h2 }, 1000);
        jQuery("#" + next + ".inner-box").animate({ bottom: '-='+h1 }, 1000);
        jQuery("#user_" + c_module + ".inner-box").promise().done(function(){
            jQuery("#user_" + c_module + ".inner-box").animate({opacity: 1}, 100);
        });
        jQuery("#" + next + ".inner-box").promise().done(function(){
            jQuery("#" + next + ".inner-box").animate({opacity: 1}, 100);
            jQuery("#user_" + c_module + ".inner-box").css('bottom', '0');
            jQuery("#" + next + ".inner-box").css('bottom', '0');
            jQuery("#user_" + c_module + ".inner-box").after(jQuery("#" + next + ".inner-box"));
            if (jQuery("#user_" + c_module + ".inner-box").is(':first-child') == true || jQuery("#user_" + c_module + ".inner-box").prev().attr('id') == "user_profile" || jQuery("#user_" + c_module + ".inner-box").prev().attr('id') == "side_column_image") {
                jQuery("#user_"+ c_module +"-up-arrow").addClass("disabled");
            }
            if (jQuery("#user_" + c_module + ".inner-box").is(':last-child') == false) {
                jQuery("#user_"+ c_module +"-down-arrow").attr('class', 'module-down-arrow');
            }
            if (jQuery("#" + next).is(':last-child') == true) {
                jQuery("#"+ next +"-down-arrow").attr('class', 'module-down-arrow disabled');
            }
            if (jQuery("#" + next).is(':first-child') == false) {
                jQuery("#"+ next +"-up-arrow").attr('class', 'module-up-arrow');
            }
        });
        }
    }

function bv_move_down(c_module) {
        var prev = jQuery("#user_" + c_module).next().attr('id');
        if (prev != undefined) {
        var side = jQuery("#user_" + c_module + ".inner-box").parent().attr('id');
        var url = "/a/profile_new/move_module_updown?module="+ c_module +"&direction=down&side="+side+"&info="+prev;
        var xhr = new XMLHttpRequest();
        xhr.open('GET', url, true);
        xhr.setRequestHeader('X-CST', window.vl_cst);

        xhr.onload = function() {
            if (xhr.status >= 200 && xhr.status < 400) {
            } else {
                // BÅ‚Ä…d
                alert("Bad response from server.");
            }
        };

        xhr.onerror = function() {
            // BÅ‚Ä…d sieciowy
            alert("Bad response from server.");
        };

        xhr.send();
        jQuery("#user_" + c_module + ".inner-box").css('opacity', '0.5');
        jQuery("#" + prev + ".inner-box").css('opacity', '0.5');
        var h1 = jQuery("#user_" + c_module + ".inner-box").outerHeight(true);
        var h2 = jQuery("#" + prev + ".inner-box").outerHeight(true);
        jQuery("#user_" + c_module + ".inner-box").animate({ bottom: '-='+h2 }, 1000);
        jQuery("#" + prev + ".inner-box").animate({ bottom: '+='+h1 }, 1000);
        jQuery("#user_" + c_module + ".inner-box").promise().done(function(){
            jQuery("#user_" + c_module + ".inner-box").animate({opacity: 1}, 100);
        });
        jQuery("#" + prev + ".inner-box").promise().done(function(){
            jQuery("#" + prev + ".inner-box").animate({opacity: 1}, 100);
            jQuery("#user_" + c_module + ".inner-box").css('bottom', '0');
            jQuery("#" + prev + ".inner-box").css('bottom', '0');
            jQuery("#user_" + c_module + ".inner-box").before(jQuery("#" + prev + ".inner-box"));
            if (jQuery("#user_" + c_module + ".inner-box").is(':last-child') == true) {
                jQuery("#user_"+ c_module +"-down-arrow").attr('class', 'module-down-arrow disabled');
            }
            if (jQuery("#user_" + c_module + ".inner-box").is(':first-child') == false) {
                jQuery("#user_"+ c_module +"-up-arrow").attr('class', 'module-up-arrow');
            }
            if (jQuery("#"+prev).is(':first-child') == true || jQuery("#"+prev).prev().attr('id') == "user_profile" || jQuery("#"+prev).prev().attr('id') == "side_column_image") {
                jQuery("#"+prev+"-up-arrow").attr('class', 'module-up-arrow disabled');
            }
            if (jQuery("#"+prev).is(':last-child') == false) {
                jQuery("#"+prev+"-down-arrow").attr('class', 'module-down-arrow');
            }
        });
        }
    }

function bv_move_left(c_module) {
        jQuery("#main-channel-right").css('pointer-events', 'none');
        jQuery("#user_" + c_module + ".inner-box").fadeTo( 500, 0 );
        var h1 = jQuery("#user_" + c_module + ".inner-box").outerHeight(true);
        var h = jQuery("#main-channel-content").height();
        jQuery.when(jQuery("#user_" + c_module + ".inner-box").fadeTo( 0, 0 )).done(function() {
            jQuery("#user_" + c_module + ".inner-box").nextAll().css('bottom', '-='+h1);
            jQuery("#user_" + c_module + ".inner-box").nextAll().animate({ bottom: 0 }, 500);
            jQuery("#user_" + c_module + ".inner-box").remove();
            jQuery("#main-channel-right").css('pointer-events', 'all');
            jQuery.ajax({
                    url: "/a/profile_new/move_module_leftright?module="+ c_module +"&direction=left&channel=" + profile_username,
                    success: function(html){
                        if(html){
                            if (jQuery("#side_column_image").length > 0) {
                                jQuery("#side_column_image").after(html);
                            }
                            else {
                                jQuery("#user_profile").after(html);
                            }
                            var h2 = jQuery("#user_" + c_module + ".inner-box").outerHeight(true);
                            jQuery("#user_" + c_module + ".inner-box").nextAll().css('bottom', '+='+h2);
                            jQuery("#user_" + c_module + ".inner-box").nextAll().animate({ bottom: 0 }, 500);
                            jQuery("#main-channel-content").css('height', h);
                            var lh = jQuery("#main-channel-left").outerHeight(true);
                            var rh = jQuery("#main-channel-right").outerHeight(true);
                            if (lh > rh) {
                            jQuery("#main-channel-content").animate({ height: lh }, 500);
                            }
                            else {
                            jQuery("#main-channel-content").animate({ height: rh }, 500);
                            }
                            jQuery("#user_" + c_module + ".inner-box").delay(500).animate({ opacity: 1 }, 500);
                        } else {
                            alert("Bad response from server.");
                        }
                    }
                });
        });
    }

function bv_move_right(c_module) {
        jQuery("#main-channel-right").css('pointer-events', 'none');
        jQuery("#user_" + c_module + ".inner-box").fadeTo( 500, 0 );
        var h1 = jQuery("#user_" + c_module + ".inner-box").outerHeight(true);
        var h = jQuery("#main-channel-content").height();
        jQuery.when(jQuery("#user_" + c_module + ".inner-box").fadeTo( 0, 0 )).done(function() {
            jQuery("#user_" + c_module + ".inner-box").css("display", "none");
            jQuery("#main-channel-content").css('height', h);
            var lh = jQuery("#main-channel-left").outerHeight(true);
            var rh = jQuery("#main-channel-right").outerHeight(true);
            jQuery("#user_" + c_module + ".inner-box").nextAll().css('bottom', '-='+h1);
            jQuery("#user_" + c_module + ".inner-box").nextAll().animate({ bottom: 0 }, 500);
            jQuery("#user_" + c_module + ".inner-box").promise().done(function(){
                if (lh > rh) {
                    jQuery("#main-channel-content").animate({ height: lh }, 500);
                }
                else {
                    jQuery("#main-channel-content").animate({ height: rh }, 500);
                }
            });
            jQuery("#user_" + c_module + ".inner-box").remove();
            jQuery("#main-channel-right").css('pointer-events', 'all');
            jQuery.ajax({
                    url: "/a/profile_new/move_module_leftright?module="+ c_module +"&direction=right&channel=" + profile_username,
                    success: function(html){
                        if(html){
                            jQuery("#main-channel-right").prepend(html);
                            var h2 = jQuery("#user_" + c_module + ".inner-box").outerHeight(true);
                            jQuery("#user_" + c_module + ".inner-box").nextAll().css('bottom', '+='+h2);
                            jQuery("#user_" + c_module + ".inner-box").nextAll().animate({ bottom: 0 }, 500);
                            jQuery("#main-channel-content").css('height', h);
                            var lh = jQuery("#main-channel-left").outerHeight(true);
                            var rh = jQuery("#main-channel-right").outerHeight(true);
                            if (lh > rh) {
                            jQuery("#main-channel-content").animate({ height: lh }, 500);
                            }
                            else {
                            jQuery("#main-channel-content").animate({ height: rh }, 500);
                            }
                            jQuery("#user_" + c_module + ".inner-box").delay(500).animate({ opacity: 1 }, 500);
                        } else {
                            alert("Bad response from server.");
                        }
                    }
                });
        });
    }
var theme_saved = false;
function bv_update_hidden_field(e) {
    if (_gel(e).checked) {
        _gel("edit_info_"+e).style.opacity = 1;
    }
    else {
        _gel("edit_info_"+e).style.opacity = 0.4;
    }
}
function bv_add_or_remove_box(e) {
    if (e.checked) {
        _gel(e.value).style.display = "block";
    }
    else {
        _gel(e.value).style.display = "none";
    }
}
function save_featured_channels() {
    var title = _gel("fc_title").value;
    var content = _gel("fc").value;
    document.getElementsByClassName('user_hubber_links_save_cancel')[0].style.opacity = 0.4;
    document.getElementsByClassName('user_hubber_links_save_cancel')[0].style.pointerEvents = 'none';
    jQuery.ajax({
        type: "POST",
        url: "/a/profile_new/save_featured_channels",
        data: {
            fc_title: title,
            fc: content
        },
        success: function(output) {
            if (output.response == "success") {
                changes_saved("hubber_links");
            }
            else if (output.response == "error") {
                alert(langs_somethingwentwrong);
                document.getElementsByClassName('user_hubber_links_save_cancel')[0].style.opacity = 1;
                document.getElementsByClassName('user_hubber_links_save_cancel')[0].style.pointerEvents = 'all';
            }
        }
    })
}  
function save_profile_info() {
    document.getElementsByClassName('user_profile_save_cancel')[0].style.opacity = 0.4;
    document.getElementsByClassName('user_profile_save_cancel')[0].style.pointerEvents = 'none';
    jQuery.ajax({
        type: "POST",
        url: "/a/profile_new/save_profile_info",
        data: {
            i_name_chk: _gel("first_name").checked,
            i_age_chk: _gel("age").checked,
            i_joined_chk: _gel("joined").checked,
            i_last_login_chk: _gel("last_login").checked,
            i_subscribers_chk: _gel("subscribers").checked,
            i_subscriptions_chk: _gel("subscriptions").checked,
            i_website_chk: _gel("website").checked,
            i_description_chk: _gel("description").checked,
            i_country_chk: _gel("country").checked,
            i_occupation_chk: _gel("occupation").checked,
            i_schools_chk: _gel("schools").checked,
            i_interests_chk: _gel("interests").checked,
            i_movies_chk: _gel("movies").checked,
            i_music_chk: _gel("music").checked,
            i_books_chk: _gel("books").checked,
            i_name: _gel("profile_edit_first_name").value,
            i_website: _gel("profile_edit_website").value,
            i_desc: _gel("profile_edit_description").value,
            i_about: _gel("profile_edit_about_me").value,
            i_country: _gel("profile_edit_country").value,
            i_occupation: _gel("profile_edit_occupation").value,
            i_schools: _gel("profile_edit_schools").value,
            i_interests: _gel("profile_edit_interests").value,
            i_movies: _gel("profile_edit_movies").value,
            i_music: _gel("profile_edit_music").value,
            i_books: _gel("profile_edit_books").value
        },
        success: function(output) {
            if (output.response == "success") {
                changes_saved("profile");
            }
            else if (output.response == "error") {
                alert(langs_somethingwentwrong);
                document.getElementsByClassName('user_profile_save_cancel')[0].style.opacity = 1;
                document.getElementsByClassName('user_profile_save_cancel')[0].style.pointerEvents = 'all';
            }
        }
    })
}
function changes_saved(e) {
        if (_gel("user_"+e).parentElement.id == "main-channel-right") {
            var side = "r";
        }
        if (_gel("user_"+e).parentElement.id == "main-channel-left") {
            var side = "l";
        }   
        jQuery.ajax({
                url: "/a/profile_new/changes_saved?module="+ e +"&side="+ side +"&channel=" + profile_username,
                success: function(html){
                    if(html){
                        jQuery("#user_"+ e).replaceWith(html);
                        if (jQuery("#user_"+ e +"_success").length < 1) {
                            jQuery('#user_'+ e +'-messages').replaceWith('<div id="user_'+ e +'_success" style="display: block;width: 90%;margin: 0 auto;margin-top: 4px;height: 36px;line-height: 36px;text-align: center;background: #dfd;color: black;">' + langs_profilechangessaved + '</div>');
                        }
                        jQuery("#user_"+ e +"_success").delay(6000).animate({ opacity: 0 }, 1000);
                        jQuery("#user_"+ e +"_success").animate({ height: 0 }, 1000);
                    } else {
                        alert("Bad response from server.");
                    }
                }
            });
    }
function save_rows(e) {
    var select = _gel("rows_to_show_"+e).value;
    document.getElementsByClassName('user_'+ e +'_save_cancel')[0].style.opacity = 0.4;
    document.getElementsByClassName('user_'+ e +'_save_cancel')[0].style.pointerEvents = 'none';
    jQuery.ajax({
        type: "POST",
        url: "/a/profile_new/save_rows",
        data: {
            rows: select,
            module: e
        },
        success: function(output) {
            if (output.response == "success") {
                changes_saved(e);
            }
            else if (output.response == "error") {
                alert(langs_somethingwentwrong);
                document.getElementsByClassName('user_'+ e +'_save_cancel')[0].style.opacity = 1;
                document.getElementsByClassName('user_'+ e +'_save_cancel')[0].style.pointerEvents = 'all';
            }
        }
    })
}
function bv_channel_edit_tab(id) {
    if (id != "close" && jQuery("#channel_tab_"+id).attr('class') != "channel_settings_tab channel_settings_tab_active") {
    var tabs = document.getElementsByClassName("channel_settings_tab");
    var boxes = document.getElementsByClassName("channel_tab_content");
    for(var i = 0; i < boxes.length; i++)
    {
        tabs[i].setAttribute("class", "channel_settings_tab");
        boxes[i].style.display = "none";
    }
    var tab = _gel("channel_tab_"+id);
    var box = _gel("tab_contents_"+id);
    var close = _gel("channel_edit_close");
    tab.classList.add('channel_settings_tab_active');
    box.style.display = "block";
    close.style.display = "block";
    }
    else {
        var tabs = document.getElementsByClassName("channel_settings_tab");
        var boxes = document.getElementsByClassName("channel_tab_content");
        var close = _gel("channel_edit_close");
        for(var i = 0; i < boxes.length; i++)
        {
            tabs[i].setAttribute("class", "channel_settings_tab");
            boxes[i].style.display = "none";
            close.style.display = "none";
        }
    }
}

function bv_popup_color_grid(e) {
    if (_gel('popup_color_grid_'+e).style.display != "block") {
        for(var i=0;i<document.getElementsByClassName('popup_color_grid').length;i++){
            document.getElementsByClassName('popup_color_grid')[i].classList.remove("color-open");
            document.getElementsByClassName('popup_color_grid')[i].style.display = "none";
    }
        _gel('popup_color_grid_'+e).style.display = "block";
        _gel('popup_color_grid_'+e).classList.add('color-open');
    }
    else {
        _gel('popup_color_grid_'+e).style.display = "none";
        _gel('popup_color_grid_'+e).classList.remove('color-open');
    }
}
function addAlpha(color, opacity) {
    var _opacity = Math.round(Math.min(Math.max(opacity || 1, 0), 1) * 255);
    return color + _opacity.toString(16).toUpperCase();
}
function bv_select_popup_color(e, a , y) {
    var sel = document.getElementsByClassName('theme_selected')[0].id;
    if (sel != "custom" && y != "no") {
        if (_gel('custom')) {
            document.getElementsByClassName('theme_selected')[0].classList.remove('theme_selected');
            _gel('custom').classList.add('theme_selected');
        }
        else {
            jQuery(".theme_selected").clone().appendTo("#theme_container");
            document.getElementsByClassName('theme_selected')[0].classList.remove('theme_selected');
            document.getElementsByClassName('theme_selected')[0].id = "custom";
            jQuery('.theme_selected div .theme_title').text("Custom");
        }
        _gel('theme_edit_name').value = "Custom";
        _gel('theme_display_name').innerHTML = "Custom";
    }

    if (a == undefined) {
        var element = document.getElementsByClassName("color-open")[0].id.slice(17);
        _gel(element+'-preview').style.backgroundColor = e;
        _gel(element).value = e;
    }
    else {
        var element = a;
    }

    if (element == "background_color") {
        var style = '#channel-body { background-color: '+e+' !important }';
        var styleSheet = document.createElement("style");
        styleSheet.innerText = style;
        document.body.appendChild(styleSheet);
    }
    else if (element == "wrapper_color") {
        var opacity = _gel('wrapper_opacity').value;
        opacity = opacity / 100;
        if (opacity > 0) {
            var e = addAlpha(e.replace("#",""),opacity);
            var e = "#" + e
        }
        var style = '.outer-box {background-color: '+e+' !important;} .outer-box-bg-color {background-color: '+e+' !important;} .outer-box-bg-as-border {border-color: '+e+' !important;} .playnav-item .selector, .outer-box-bg-color, .outer-box {background-color: '+e+' !important;} #playnav-chevron {border-left-color: '+e+' !important;} #masthead-container { border-bottom: 3px solid '+e+' !important }';
        var styleSheet = document.createElement("style");
        styleSheet.innerText = style;
        document.body.appendChild(styleSheet);
    }
    else if (element == "wrapper_text_color") {
        var style = '.outer-box {color: '+e+' !important;} .outer-box-bg-color {color: '+e+' !important;} .outer-box-color {color: '+e+' !important;} .outer-box-color-as-border-color {border-color: '+e+' !important;} .panel-tab-selected .playnav-bottom-link > a {color: '+e+' !important;}';
        var styleSheet = document.createElement("style");
        styleSheet.innerText = style;
        document.body.appendChild(styleSheet);
    }
    else if (element == "wrapper_link_color") {
        var style = '.playnav-bottom-link > a {color: '+e+' !important;}';
        var styleSheet = document.createElement("style");
        styleSheet.innerText = style;
        document.body.appendChild(styleSheet);
    }
    else if (element == "box_background_color") {
        var opacity = _gel('box_opacity').value;
        opacity = opacity / 100;
        if (opacity > 0) {
            var e_2 = addAlpha(e.replace("#",""),opacity);
            var e_2 = "#" + e_2;
            var style = '.inner-box {background-color: '+e_2+' !important;} .inner-box-colors {background-color: '+e_2+' !important;} .inner-box-bg-color {background-color: '+e_2+' !important;} .panel-tab-selected .panel-tab-indicator-arrow {border-bottom-color: '+e_2+' !important;} #playnav-video-panel-loading {background-color: '+e_2+' !important;} a.view-button-selected .a, .view-button:hover .a { background-color: '+e+' !important; } .view-button .tri { border-left-color: '+e+' !important; } a.view-button-selected .tri { border-top-color: '+e+' !important; border-bottom-color: '+e+' !important; } a.view-button-selected .tri, .view-button:hover .tri {border-top-color: '+e+' !important;border-bottom-color: '+e+' !important;background-color: '+e+' !important;} #playnav-navbar a.navbar-tab-selected, #playnav-navbar a.navbar-tab:hover {color: '+e+' !important;} #playnav-video-panel-loading {background-color: '+e+' !important;}';
        }
        else {
            var style = '.inner-box {background-color: '+e+' !important;} .inner-box-colors {background-color: '+e+' !important;} .inner-box-bg-color {background-color: '+e+' !important;} .panel-tab-selected .panel-tab-indicator-arrow {border-bottom-color: '+e+' !important;} #playnav-video-panel-loading {background-color: '+e+' !important;} a.view-button-selected .a, .view-button:hover .a { background-color: '+e+' !important; } .view-button .tri { border-left-color: '+e+' !important; } a.view-button-selected .tri { border-top-color: '+e+' !important; border-bottom-color: '+e+' !important; } a.view-button-selected .tri, .view-button:hover .tri {border-top-color: '+e+' !important;border-bottom-color: '+e+' !important;background-color: '+e+' !important;} #playnav-navbar a.navbar-tab-selected, #playnav-navbar a.navbar-tab:hover {color: '+e+' !important;} #playnav-video-panel-loading {background-color: '+e+' !important;}';
        }
        var styleSheet = document.createElement("style");
        styleSheet.innerText = style;
        document.body.appendChild(styleSheet);
    }
    else if (element == "title_text_color") {
        var style = '.title-text-color {color: '+e+' !important;} a.title-text-color, .title-text-color a {color: '+e+' !important;} a.view-button-selected, a.view-button:hover, #playnav-navbar a.navbar-tab-selected, #playnav-navbar a.navbar-tab:hover { background-color: '+e+' !important; } a.view-button-selected .tri, a.view-button:hover .tri {border-left-color: '+e+' !important; ?>!important;}';
        var styleSheet = document.createElement("style");
        styleSheet.innerText = style;
        document.body.appendChild(styleSheet);
    }
    else if (element == "link_color") {
        var style = '.outer-box .inner-box-bg-color a {color: '+e+';}.outer-box .inner-box-link-color {color: '+e+' !important;}.outer-box a {color: '+e+';}.view-button .a {background-color: '+e+' ;}.view-button .tri {background-color: '+e+' ;}.view-button .tri {border-top-color: '+e+';border-bottom-color: '+e+';}.view-button .a {background-color: '+e+' !important;}.link-as-border-color {border-color: '+e+' !important;}.channel-cmd {border-bottom-color: '+e+' !important;}.outer-box .inner-box a, .outer-box .inner-box-colors a {color: '+e+';}';
        var styleSheet = document.createElement("style");
        styleSheet.innerText = style;
        document.body.appendChild(styleSheet);
    }
    else if (element == "body_text_color") {
        var style = 'a.inner-box-color-as-link, .inner-box-colors .playnav-show .show-facets .show-mini-description, .inner-box-color, .inner-box {color: '+e+' !important;} .inner-box-colors {color: '+e+' !important;}';
        var styleSheet = document.createElement("style");
        styleSheet.innerText = style;
        document.body.appendChild(styleSheet);
    }
    _gel('popup_color_grid_'+element).style.display = "none";
    _gel('popup_color_grid_'+element).classList.remove('color-open');
}
function change_channel_font(y) {
    var sel = document.getElementsByClassName('theme_selected')[0].id;
    if (sel != "custom" && y != "no") {
        if (_gel('custom')) {
            document.getElementsByClassName('theme_selected')[0].classList.remove('theme_selected');
            _gel('custom').classList.add('theme_selected');
        }
        else {
            jQuery(".theme_selected").clone().appendTo("#theme_container");
            document.getElementsByClassName('theme_selected')[0].classList.remove('theme_selected');
            document.getElementsByClassName('theme_selected')[0].id = "custom";
            jQuery('.theme_selected div .theme_title').text("Custom");
        }
        _gel('theme_edit_name').value = "Custom";
        _gel('theme_display_name').innerHTML = "Custom";
    }
    var font = _gel('font').value;
    var style = 'body, #channel-body {font-family: '+font+' !important;} .outer-box .inner-box a, .outer-box .inner-box-colors a {font-family: '+font+' !important;}';
    var styleSheet = document.createElement("style");
    styleSheet.innerText = style;
    document.body.appendChild(styleSheet);
}
function edit_wrapper_opacity(y) {
    var sel = document.getElementsByClassName('theme_selected')[0].id;
    if (sel != "custom" && y != "no") {
        if (_gel('custom')) {
            document.getElementsByClassName('theme_selected')[0].classList.remove('theme_selected');
            _gel('custom').classList.add('theme_selected');
        }
        else {
            jQuery(".theme_selected").clone().appendTo("#theme_container");
            document.getElementsByClassName('theme_selected')[0].classList.remove('theme_selected');
            document.getElementsByClassName('theme_selected')[0].id = "custom";
            jQuery('.theme_selected div .theme_title').text("Custom");
        }
        _gel('theme_edit_name').value = "Custom";
        _gel('theme_display_name').innerHTML = "Custom";
    }
    var opacity = _gel('wrapper_opacity').value;
    opacity = opacity / 100;
    var color = jQuery('.outer-box').css('backgroundColor');
    var alpha = parseFloat(color.split(',')[3]);
    if (isNaN(alpha)) {
        var final = color.replace(')', ', '+ opacity +')');
        final = final.replace('rgb', 'rgba');
    }
    else {
    var a = color.slice(5).split(',');
    var final ='rgba('+a[0]+','+parseInt(a[1])+','+parseInt(a[2])+','+opacity+')';
    }
    var style = '.outer-box {background-color: '+final+' !important;} .outer-box-bg-color {background-color: '+final+' !important;} .outer-box-bg-as-border {border-color: '+final+' !important;} .playnav-item .selector, .outer-box-bg-color, .outer-box {background-color: '+final+' !important;} #playnav-chevron {border-left-color: '+final+' !important;}';
        var styleSheet = document.createElement("style");
        styleSheet.innerText = style;
        document.body.appendChild(styleSheet);
    var sel = document.getElementsByClassName('theme_selected')[0].id;
    if (sel != "custom") {
        if (_gel('custom')) {
            document.getElementsByClassName('theme_selected')[0].classList.remove('theme_selected');
            _gel('custom').classList.add('theme_selected');
        }
        else {
            jQuery(".theme_selected").clone().appendTo("#theme_container");
            document.getElementsByClassName('theme_selected')[0].classList.remove('theme_selected');
            document.getElementsByClassName('theme_selected')[0].id = "custom";
            jQuery('.theme_selected div .theme_title').text("Custom");
        }
        _gel('theme_edit_name').value = "Custom";
        _gel('theme_display_name').innerHTML = "Custom";
    }
}
function edit_box_opacity(y) {
    var sel = document.getElementsByClassName('theme_selected')[0].id;
    if (sel != "custom" && y != "no") {
        if (_gel('custom')) {
            document.getElementsByClassName('theme_selected')[0].classList.remove('theme_selected');
            _gel('custom').classList.add('theme_selected');
        }
        else {
            jQuery(".theme_selected").clone().appendTo("#theme_container");
            document.getElementsByClassName('theme_selected')[0].classList.remove('theme_selected');
            document.getElementsByClassName('theme_selected')[0].id = "custom";
            jQuery('.theme_selected div .theme_title').text("Custom");
        }
        _gel('theme_edit_name').value = "Custom";
        _gel('theme_display_name').innerHTML = "Custom";
    }
    var opacity = _gel('box_opacity').value;
    opacity = opacity / 100;
    var color = jQuery('.inner-box').css('backgroundColor');
    var alpha = parseFloat(color.split(',')[3]);
    if (isNaN(alpha)) {
        var final = color.replace(')', ', '+ opacity +')');
        final = final.replace('rgb', 'rgba');
    }
    else {
    var a = color.slice(5).split(',');
    var final ='rgba('+a[0]+','+parseInt(a[1])+','+parseInt(a[2])+','+opacity+')';
    }
    var style = '.inner-box {background-color: '+final+' !important;} .inner-box-colors {background-color: '+final+' !important;} .inner-box-bg-color {background-color: '+final+' !important;} .panel-tab-selected .panel-tab-indicator-arrow {border-bottom-color: '+final+' !important;} #playnav-video-panel-loading {background-color: '+final+' !important;}';
        var styleSheet = document.createElement("style");
        styleSheet.innerText = style;
        document.body.appendChild(styleSheet);
    var sel = document.getElementsByClassName('theme_selected')[0].id;
    if (sel != "custom") {
        if (_gel('custom')) {
            document.getElementsByClassName('theme_selected')[0].classList.remove('theme_selected');
            _gel('custom').classList.add('theme_selected');
        }
        else {
            jQuery(".theme_selected").clone().appendTo("#theme_container");
            document.getElementsByClassName('theme_selected')[0].classList.remove('theme_selected');
            document.getElementsByClassName('theme_selected')[0].id = "custom";
            jQuery('.theme_selected div .theme_title').text("Custom");
        }
        _gel('theme_edit_name').value = "Custom";
        _gel('theme_display_name').innerHTML = "Custom";
    }
}
function bv_color_picker_keypress(e) {
    if (e.value.length == 7) {
        _gel(e.id+'-preview').style.backgroundColor = e.value;
        bv_select_popup_color(e.value,e.id);
    }
}
function repeat_background() {
    var checked = _gel("background_repeat_check").checked;
    var sel = document.getElementsByClassName('theme_selected')[0].id;
    if (sel != "custom") {
        if (_gel('custom')) {
            document.getElementsByClassName('theme_selected')[0].classList.remove('theme_selected');
            _gel('custom').classList.add('theme_selected');
        }
        else {
            jQuery(".theme_selected").clone().appendTo("#theme_container");
            document.getElementsByClassName('theme_selected')[0].classList.remove('theme_selected');
            document.getElementsByClassName('theme_selected')[0].id = "custom";
            jQuery('.theme_selected div .theme_title').text("Custom");
        }
        _gel('theme_edit_name').value = "Custom";
        _gel('theme_display_name').innerHTML = "Custom";
    }
    if (checked == true) {
        var style = 'body, #channel-body {background-repeat: repeat !important;}';
        var styleSheet = document.createElement("style");
        styleSheet.innerText = style;
        document.body.appendChild(styleSheet);
    }
    else {
        var style = 'body, #channel-body {background-repeat: no-repeat !important;}';
        var styleSheet = document.createElement("style");
        styleSheet.innerText = style;
        document.body.appendChild(styleSheet);
    }
}
function bv_save_themes() {
    var theme = _gel('theme_edit_name').value;
    var font = _gel('font').value;
    var background_color = _gel('background_color').value;
    var wrapper_color = _gel('wrapper_color').value;
    var wrapper_text_color = _gel('wrapper_text_color').value;
    var wrapper_link_color = _gel('wrapper_link_color').value;
    var wrapper_opacity = _gel('wrapper_opacity').value / 100;
    var repeat_background = _gel('background_repeat_check').checked ? 1 : 0;
    var box_background_color = _gel('box_background_color').value;
    var title_text_color = _gel('title_text_color').value;
    var link_color = _gel('link_color').value;
    var body_text_color = _gel('body_text_color').value;
    var box_opacity = _gel('box_opacity').value / 100;
    _gel('save_theme_overlay').style.visibility = "visible";
    jQuery.ajax({
            type: "POST",
            url: "/a/profile_new/save_theme",
            data: {
                theme: theme,
                font: font,
                background_color: background_color,
                wrapper_color: wrapper_color,
                wrapper_text_color: wrapper_text_color,
                wrapper_link_color: wrapper_link_color,
                wrapper_opacity: wrapper_opacity,
                repeat_background: repeat_background,
                box_background_color: box_background_color,
                title_text_color: title_text_color,
                link_color: link_color,
                body_text_color: body_text_color,
                box_opacity: box_opacity,
                chn_radius: _gel('chn_radius').value,
                avt_radius: _gel('avt_radius').value
            },
            success: function(output) {
                if (output.response == "success") {
                    _gel('save_theme_overlay').style.visibility = "hidden";
                    theme_saved = true;
                    bv_channel_edit_tab('close');
                    theme_changes_saved();
                }
                else if (output.response == "error") {
                    alert(langs_somethingwentwrong);
                }
            }
        });
}
function theme_changes_saved() {
            jQuery.ajax({
                    url: "/a/profile_new/reload_themes?channel=" + profile_username,
                    success: function(html){
                        if(html){
                            jQuery("#tab_contents_colors").replaceWith(html);
                        } else {
                            alert("Bad response from server.");
                        }
                    }
                });
    }
function deleteBackgroundImage() {
    var url = "/a/profile_new/delete_background_image";
        var xhr = new XMLHttpRequest();
        xhr.open('GET', url, true);
        xhr.setRequestHeader('X-CST', window.vl_cst);

        xhr.onload = function() {
            if (xhr.status >= 200 && xhr.status < 400) {
                var style = 'body, #channel-body {background-image: none;}';
                var styleSheet = document.createElement("style");
                styleSheet.innerText = style;
                document.body.appendChild(styleSheet);
                jQuery('#delete_background_image').replaceWith('<input name="body_background_image_path" id="body_background_image_path" type="file" onchange="uploadBackgroundImage();" style="font-size: 9px;">')
            } else {
                showErrorMessage();
            }
        };

        xhr.onerror = function() {
            showErrorMessage();
        };

        xhr.send();
}
function randomIntFromInterval(min, max) { // min and max included 
  return Math.floor(Math.random() * (max - min + 1) + min)
}
function uploadBackgroundImage() {
    var property = _gel('body_background_image_path').files[0];
    var image_name = property.name;
    var image_extension = image_name.split('.').pop().toLowerCase();
    if (jQuery.inArray(image_extension, ['jpg', 'jpeg', 'pjpeg', 'png', 'bmp']) == -1) {
        jQuery('#msg').html('Invalid image file!');
        return false;
    }
    var formData = new FormData();
    formData.append("file", property);
    jQuery.ajax({
            type:'POST',
            url: '/a/profile_new/upload_background_image',
            data:formData,
            cache:false,
            contentType: false,
            processData: false,
            success:function(data){
                var style = 'body, #channel-body {background-image: url(/vi/cover/' + profile_username + '.jpg?'+randomIntFromInterval(1000, 10000000)+');}';
                var styleSheet = document.createElement("style");
                styleSheet.innerText = style;
                document.body.appendChild(styleSheet);
                jQuery('#body_background_image_path').replaceWith('<a href="#" id="delete_background_image" onclick="deleteBackgroundImage();return false;">Delete</a>')
                console.log("success");
                console.log(data);
            },
            error: function(data){
                alert(langs_somethingwentwrong);
            }
        });
}

function change_radius() {
    var sel = document.getElementsByClassName('theme_selected')[0].id;
    if (sel != "custom") {
        if (_gel('custom')) {
            document.getElementsByClassName('theme_selected')[0].classList.remove('theme_selected');
            _gel('custom').classList.add('theme_selected');
        }
        else {
            jQuery(".theme_selected").clone().appendTo("#theme_container");
            document.getElementsByClassName('theme_selected')[0].classList.remove('theme_selected');
            document.getElementsByClassName('theme_selected')[0].id = "custom";
            jQuery('.theme_selected div .theme_title').text("Custom");
        }
        _gel('theme_edit_name').value = "Custom";
        _gel('theme_display_name').innerHTML = "Custom";
    }
    var r = _gel('chn_radius').value, a = _gel('avt_radius').value;
    var style = '.outer-box, .inner-box, .inner-box-bg-color, .inner-box-colors {border-radius: '+r+'px !important;} .user-thumb-xlarge, .user-thumb-large, .user-thumb-xlarge img, .user-thumb-large img, #user_profile .user-thumb-large {border-radius: '+a+'px !important;}';
    var styleSheet = document.createElement("style");
    styleSheet.innerText = style;
    document.body.appendChild(styleSheet);
}
