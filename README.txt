CHRIST HOTEL - MINI PROJECT

PROJECT FOLDER
Copy this folder to C:\xampp\htdocs\christ_hotel
Website: http://localhost/christ_hotel/
Admin:   http://localhost/christ_hotel/admin/

SAFE DATABASE SETUP (IMPORTANT)
This mini-project uses its own database: christ_hotel_mini.
It does NOT use hotel_project or hotel_booking. Do not import this SQL into either of those databases.

1. Start Apache and MySQL in XAMPP.
2. Open http://localhost/phpmyadmin
3. Click the Import tab (do not select hotel_project or hotel_booking first).
4. Choose database/christ_hotel_mini.sql and click Import.
   The SQL creates and selects only christ_hotel_mini. It contains no DROP or DELETE commands.
5. Open http://localhost/christ_hotel/

DATABASE CONNECTION
config.php uses localhost, username root, blank password, database christ_hotel_mini.
If your MySQL root account has a password, update only the password in config.php.

CUSTOMER FEATURES
- Registration and login with hashed passwords and prepared SQL statements.
- Phone number accepts exactly 10 digits; email is validated; password minimum is 8 characters; confirmation must match.
- Room listing, date-based availability and one-room booking.
- Booking accepts 0 adults if at least one child is selected; adult and child totals cannot exceed room capacities.
- Children under 5 are free; children aged 5 or older are charged half the room rate per child per night.
- Demo payment: 50% advance, remaining 50% payable at hotel. No real payment is taken.
- My Bookings and automatic carousel with previous/next controls.

ADMIN PANEL
Demo username: admin
Demo password: admin123
Admin can view dashboard counts, add/edit/remove rooms, view bookings and view registered users.
Room capacity fields are MAXIMUM adults and MAXIMUM children. Room removal hides it without deleting booking history.

NOTES
- Test locally with XAMPP before submission.
- This is a college demonstration project, not a production payment system.
- Change demo admin credentials before any public deployment.
