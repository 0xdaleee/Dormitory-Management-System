<!DOCTYPE html>
<html lang="en">
    <head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign In - Roomly</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/style.css">
    </head>
    <body>
    <main>
        <section class="login-section">
        <div class="login-card">
            <div class="login-header">
                <div class="brand">
                    <div class="logo-mark" aria-hidden="true"></div>
                    <h3>Roomly</h3>
                </div>
                <div class="login-titles">
                    <h2>Sign in to your account</h2>
                    <p>Manage your rooms, tenants, and monthly bills.</p>
                </div>
            </div>

            <forms method="POST">
               <div>
                <label for="uname">Username</label>
                <input type="text" id="uname" name="uname" placeholder="Username" required>
               </div>
               <div>
                <label for="password">Password</label>
                <input type="password" id="password" name="password" placeholder="Password" required>
               </div>

                 <button type="login" id="login" name="login">Login</button>
            </forms>

            <div class="login-footer">
                <span>No account yet?</span>
                <a href="register.php">Create an account</a>
            </div>
        </div>
        </section>
    </main>
    </body>
</html>




<?php
//PHP code goes through here


?>