USE myfklab;
START TRANSACTION;
INSERT INTO labs(lab_code,lab_name,location,capacity) VALUES
('NET','Networking Laboratory','Demo block A · Level 1',24),('IOT','IoT and Embedded Systems Laboratory','Demo block A · Level 2',20),
('SEC','Cybersecurity Laboratory','Demo block B · Level 1',18),('SWE','Software Engineering Laboratory','Demo block B · Level 2',32);
INSERT INTO spaces(space_code,space_type,capacity,lab_id) SELECT 'Room A','Room',capacity,lab_id FROM labs;
INSERT INTO spaces(space_code,space_type,capacity,lab_id) SELECT 'WS-01','Workstation',1,lab_id FROM labs;
COMMIT;
