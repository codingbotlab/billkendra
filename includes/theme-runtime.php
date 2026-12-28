<?php
// Shared QuickBill-inspired blue color palette. Color-only: no layout, spacing, sizing, typography or geometry changes.
echo '<style id="bk-quickbill-blue-theme">
:root{
 --bk-primary:#2457a7;
 --bk-accent:#4285d4;
 --bk-page:#eaf2fc;
 --bk-surface:#ffffff;
 --bk-text:#20324b;
 --bk-sidebar:#17365f;
}
body{background:#eaf2fc!important;color:#20324b!important}
.top,.appbar{background:#17365f!important;color:#fff!important}
.top a,.appbar a{color:#fff!important}
.bk-main-nav,.nav,.menubar{background:#dceafb!important;border-color:#9bbbe5!important;color:#17365f!important}
.bk-main-nav a,.nav a,.menubar a{color:#17365f!important}
.bk-main-nav .bk-submenu,.submenu,.dropdown-menu{background:#edf5ff!important;border-color:#9bbbe5!important;color:#17365f!important}
.bk-main-nav .bk-submenu a:hover,.bk-main-nav .bk-nav-parent:hover,.bk-main-nav .bk-nav-link:hover,.nav a:hover,.menubar a:hover,.submenu a:hover{background:#c8def8!important;color:#123f7a!important}
.bk-main-nav .is-active,.nav a.active,.menu.active{background:#c8def8!important;color:#174f91!important}
.panel,.stat,.stat-card,.card,.customer-card,.invoice-card,.settings-drawer,.tablewrap,.table-wrap,.table-responsive,.table-container{border-color:#b7cdea!important}
button,.btn,.action,.save-bill{background:#d8e9fc!important;border-color:#8eb3e2!important;color:#173f70!important}
.btn:not(.secondary),.btn.primary,.save-bill{background:#2457a7!important;border-color:#2457a7!important;color:#fff!important}
.btn.secondary{background:#e4effc!important;border-color:#a9c5e8!important;color:#234b7b!important}
input,select,textarea{background:#fff!important;color:#20324b!important;border-color:#a9c4e5!important}
input:focus,select:focus,textarea:focus{outline-color:#4285d4!important}
th{background:#dceafb!important;color:#17365f!important;border-color:#b7cdea!important}
td,tr{border-color:#d7e5f5!important}
table tbody tr:hover{background:#edf5ff!important}
.sidebar,.side-nav{background:#17365f!important;color:#fff!important}
.sidebar a,.side-nav a{color:#fff!important}
.bk-nav-toggle{background:#dceafb!important;border-color:#9bbbe5!important;color:#17365f!important}
.bk-main-nav .bk-submenu{box-shadow:0 8px 22px #17365f22}
</style>';
?>
