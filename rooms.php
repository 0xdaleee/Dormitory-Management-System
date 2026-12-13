<!DOCTYPE html>
<html lang="en">
    <head>
    <title>rooms</title>
    </head>
    <body>
        <main>
            <section class="room-section">
            <div>
                <forms>
                    <div>
                        <label for="room-number">Room Number</label>
                        <input type="text" id="room-number" name="room-number" placeholder="Enter Room Number" required>
                    </div>
                    <div>
                        <label for="type-of-room">Type of Room</label>
                         <input type="text" id="type-of-room" name="type-of-room" placeholder="Type of Room" required>
                    </div>
                    <div>
                        <label for="maximum-occupants">Maximum Occupants</label>
                        <input type="text" id="maximum-occupants" name="maximum-occupants" placeholder="Enter Capacity" required>
                    </div>
                    <div>
                        <label for="monthly-rate">Monthly Rate</label>
                        <input type="text" id="monthly-rate" name="monthly-rate" placeholder="Enter monthy rate" required>
                    </div>
                    <div>
                        <label for="status">Status</label>
                        <select id="status">
                            <option value="">Select Status</option>
                            <option value="Available">Available</option>
                            <option value="Occupied">Occupied</option>
                        </select>
                    </div>

                    <button type="submit">Add room</button>
                </forms>
            </div>
            </section>
        </main>
    </body>
</html>

<?php
//! IMPORTANT: code goes here
//! TODO: connection to forms
?>