<!DOCTYPE html>
<html lang="en">
    <head>
    <meta charset="UTF-8">
    </head>
    <body>
    <main>
        <section class="register-section">
        <div>
            <div>
                <h3>Roomly</h3>
                <h2>Create an Account</h2>
                <p>mamaya na to hahaha</p>
            </div>
            <forms>
                <div>
                    <label for="fname">First Name</label>
                    <input type="text" id="fname" name="fname"  placeholder="First Name" required>
                </div>
                <div>
                    <label for="mname">Middle Name</label>
                    <input type="text" id="mname" name="mname" placeholder="Middle Name">
                </div>
                <div>
                    <label for="lname">Last Name</label>
                    <input type="text" id="lname" name="lname" placeholder="Last Name" required>
                </div>
               <div>
                <label for="uname">Username</label>
                <input type="text" id="uname" name="uname" placeholder="Username" required>
               </div>
               <div>
                <label for="uname">Role</label>
                <select id="role" name="role">
                    <option value="">Choose a Role</option>
                    <option value="Dormitory Admin">Dormitory Admin</option>
                    <option value="Tenants">Tenants</option>
                </select>
               </div>
               <div>
                <label for="password">Password</label>
                <input type="password" id="password" name="password" placeholder="Password" minlength="8" required>
               </div>
               <div>
                <label for="confirm_password">Confirm Password</label>
                <input type="password" id="confirm_password" name="confirm_password" placeholder="Confirm Password" required>
               </div>

               <button id="create_account" name="create_account">Create an Account</button>
            </forms>
        </div>
        </section>
    </main>
    </body>
</html>