<?php
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/../app/core.php';
tx(function(){
    query("UPDATE privilege_restrictions SET restriction_status='Expired' WHERE restriction_status='Active' AND end_date<CURDATE()");
    query("UPDATE lab_reservations SET booking_status='Completed' WHERE booking_status='Confirmed' AND TIMESTAMP(booking_date,end_time)<=NOW()");
});
echo "Reservation and restriction history updated.\n";
