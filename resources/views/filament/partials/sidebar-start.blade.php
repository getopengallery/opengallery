{{--
    Runs before Filament reads which navigation groups are folded: browsers
    that remembered a choice before Settings and System started folded get
    the new default once (the key names that change).
--}}
<script>
    if (localStorage.getItem('og:sidebar-defaults') !== '1') {
        localStorage.removeItem('filament:sidebar:collapsed_groups')
        localStorage.setItem('og:sidebar-defaults', '1')
    }
</script>
