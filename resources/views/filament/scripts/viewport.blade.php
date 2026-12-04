<script>
    (function () {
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
