<?php
// Database connection for Dink-a-Ling (PickleballDB)
// Every page that needs the database just does: include 'config/db.php';
// After that, $connect is ready to use with sqlsrv_query().

$serverName = "LAPTOP-7MIA4BCT\\SQLEXPRESS";
$connectionOptions = [
    "Database" => "PickleballDB",
    "UID" => "",
    "PWD" => "",
    // UTF-8 so names like "Dasmariñas" and the peso sign (₱) come out right
    "CharacterSet" => "UTF-8"
];

// Connect to the database
$connect = sqlsrv_connect($serverName, $connectionOptions);

if ($connect == false) {
    die(print_r(sqlsrv_errors(), true));
}

// No closing PHP tag on purpose: a stray space or newline after it
// would be sent to the browser and break header("Location: ...") redirects.
