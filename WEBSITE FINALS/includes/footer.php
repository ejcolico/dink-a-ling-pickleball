<?php
// Shared bottom of every page: closes <main>, shows the footer, loads Bootstrap JS.
if (!isset($base)) {
    $base = '';
}
?>
</main>

<footer class="bg-sky mt-5 d-print-none">
    <div class="container py-4">
        <div class="row gy-3 align-items-center">
            <div class="col-12 col-md-6">
                <p class="brand-logo fs-4 mb-0"><i class="fa-solid fa-table-tennis-paddle-ball me-2"></i>Dink-a-Ling</p>
                <p class="small mb-0">Play Together: Sports Hub &amp; Community</p>
            </div>
            <div class="col-12 col-md-6 text-md-end">
                <a href="<?php echo $base; ?>courts.php" class="link-dark text-decoration-none me-3">Courts</a>
                <a href="<?php echo $base; ?>open_plays.php" class="link-dark text-decoration-none me-3">Open Plays</a>
                <a href="<?php echo $base; ?>about.php" class="link-dark text-decoration-none">About</a>
            </div>
        </div>
        <hr>
        <p class="small mb-0 text-center">&copy; <?php echo date('Y'); ?> Dink-a-Ling &middot; Web Development Final Project</p>
    </div>
</footer>

<!-- Bootstrap JS (needed for the navbar toggle, dropdowns, alerts and collapse) -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.bundle.min.js"
        integrity="sha384-kenU1KFdBIe4zVF0s0G1M5b4hcpxyD9F7jL+jjXkk+Q2h455rYXK/7HAuoJl+0I4" crossorigin="anonymous"></script>
</body>
</html>
