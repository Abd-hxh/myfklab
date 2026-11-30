# Design and implementation scope
The supplied use-case diagram, ERD, nine UWE page diagrams and master specification drive this implementation. The separately named Proposal_Group2_Section1A_MyFKLab.pdf and standalone data dictionary were unavailable. The text specification resolves the login/registration wording and the diagram's “Stuff” actor as technical staff. Reports are shared views across the four modules.
 
One public front controller loads a PDO connection, refreshes the approved user's role on each request, checks the route and CSRF token, then dispatches a transaction or renders a page. Templates share form and table helpers. Laboratories contain individually reservable rooms/workstations. Availability is per space as in the ERD. Open bookings never overlap on the same space. Documents are private files, delivered through an ownership-checked controller. All dates follow Kuala Lumpur local time.

Implementation order: establish configuration and schema, add authentication and layouts, connect transactions, then verify workflows and document outstanding runtime checks.
