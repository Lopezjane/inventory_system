
<?php
$basePath = $basePath ?? "";
$activePage = $activePage ?? "";
?>

<aside class="app-sidebar">

    <div class="sidebar-brand">
        Office Supplies<br>
        Inventory System
    </div>

    <nav class="sidebar-nav">

        <a href="<?php echo $basePath; ?>dashboard.php"
           class="<?php echo $activePage === 'dashboard' ? 'active' : ''; ?>">
            Dashboard
        </a>

        <a href="<?php echo $basePath; ?>modules/categories/index.php"
           class="<?php echo $activePage === 'categories' ? 'active' : ''; ?>">
            Categories
        </a>

        <a href="<?php echo $basePath; ?>modules/supplies/index.php"
           class="<?php echo $activePage === 'supplies' ? 'active' : ''; ?>">
            Supplies
        </a>

        <a href="<?php echo $basePath; ?>modules/inventory/index.php"
           class="<?php echo $activePage === 'inventory' ? 'active' : ''; ?>">
            Inventory History
        </a>

        <a href="<?php echo $basePath; ?>modules/staff/index.php"
           class="<?php echo $activePage === 'staff' ? 'active' : ''; ?>">
            Staff
        </a>

        <a href="<?php echo $basePath; ?>modules/reports/index.php"
           class="<?php echo $activePage === 'reports' ? 'active' : ''; ?>">
            Reports
        </a>

    </nav>

    <div class="sidebar-footer">
        <a href="<?php echo $basePath; ?>logout.php" class="logout-link">
            Logout
        </a>
    </div>

</aside>
