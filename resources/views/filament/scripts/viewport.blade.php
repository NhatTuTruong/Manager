<script>
    (function () {
        var dockedSidebar = window.matchMedia('(min-width: 64rem) and (max-width: 120rem)').matches;

        if (dockedSidebar && localStorage.getItem('aff:sidebar:collapsed-default') !== '1') {
            localStorage.setItem('filament:sidebar:desktop_open', 'false');
            localStorage.setItem('aff:sidebar:collapsed-default', '1');
        }

        var mobile = window.matchMedia('(max-width: 639px)').matches;
        var next = mobile ? 'mobile' : 'desktop';
        var match = document.cookie.match(/(?:^|; )aff_viewport=([^;]*)/);
        var current = match ? decodeURIComponent(match[1]) : null;

        if (current === next) {
            return;
        }

        document.cookie = 'aff_viewport=' + next + ';path=/;max-age=31536000;SameSite=Lax';
        window.location.reload();
    })();
</script>
