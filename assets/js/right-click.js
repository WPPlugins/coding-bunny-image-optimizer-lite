jQuery(function($){
    $('body').on('contextmenu dragstart', 'img', function(e){
        return false;
    });
});