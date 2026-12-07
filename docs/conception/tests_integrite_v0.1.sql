\set ON_ERROR_STOP 0
insert into organizations(name,slug) values ('A','a'),('B','b');
insert into users(organization_id,name,email,password,role) values (1,'Admin A','a@x.cm','h','org_admin'),(2,'Admin B','b@x.cm','h','org_admin');
insert into employees(organization_id,employee_number,first_name,last_name) values (1,'EMP-2026-001','Martin','Kamga'),(2,'EMP-2026-001','Paul','B');
\echo '--- T1 matricule dupliqué même org (doit échouer)'
insert into employees(organization_id,employee_number,first_name,last_name) values (1,'EMP-2026-001','X','Y');
insert into employee_badges(organization_id,employee_id,badge_number,token_hash) values (1,1,'B1',repeat('a',64));
\echo '--- T2 deuxième badge actif (doit échouer)'
insert into employee_badges(organization_id,employee_id,badge_number,token_hash) values (1,1,'B2',repeat('b',64));
\echo '--- T3 badge org A pour employé org B (doit échouer)'
insert into employee_badges(organization_id,employee_id,badge_number,token_hash) values (1,2,'B3',repeat('c',64));
insert into devices(organization_id,name,status,token_hash) values (1,'Kiosque A','active',repeat('d',64)),(2,'Kiosque B','active',repeat('e',64));
insert into work_sessions(organization_id,employee_id,service_date,state,opened_at) values (1,1,'2026-12-07','working',now());
insert into attendance_logs(event_uuid,organization_id,employee_id,badge_id,device_id,work_session_id,event_type,selection_mode,occurred_at,device_sequence,was_offline,capture_status,processing_status)
 values ('11111111-1111-1111-1111-111111111111',1,1,1,1,1,'arrival','auto',now(),1,false,'captured','accepted');
\echo '--- T4 même event_uuid (doit échouer / ON CONFLICT ignoré)'
insert into attendance_logs(event_uuid,organization_id,employee_id,badge_id,device_id,work_session_id,event_type,selection_mode,occurred_at,device_sequence,was_offline,capture_status,processing_status)
 values ('11111111-1111-1111-1111-111111111111',1,1,1,1,1,'arrival','auto',now(),2,false,'captured','accepted') on conflict (event_uuid) do nothing returning id;
\echo '--- T5 pointage avec kiosque de org B (doit échouer)'
insert into attendance_logs(event_uuid,organization_id,employee_id,badge_id,device_id,event_type,selection_mode,occurred_at,device_sequence,was_offline,capture_status,processing_status)
 values (gen_random_uuid(),1,1,1,2,'arrival','auto',now(),5,false,'captured','accepted');
\echo '--- T6 modification événement brut (doit échouer)'
update attendance_logs set occurred_at = now() where id = 1;
\echo '--- T7 deuxième session même jour (doit échouer)'
insert into work_sessions(organization_id,employee_id,service_date,state) values (1,1,'2026-12-07','working');
insert into work_schedules(organization_id,name) values (1,'Standard');
insert into employee_schedule_assignments(organization_id,employee_id,work_schedule_id,effective_from) values (1,1,1,'2026-01-01');
\echo '--- T8 affectation qui chevauche (doit échouer)'
insert into employee_schedule_assignments(organization_id,employee_id,work_schedule_id,effective_from,effective_to) values (1,1,1,'2026-06-01','2026-06-30');
\echo '--- T9 régularisation OK + anomalie résolue sans note (doit échouer)'
insert into attendance_adjustments(organization_id,employee_id,source_attendance_log_id,service_date,event_type,original_time,corrected_time,reason,author_id) values (1,1,1,'2026-12-07','arrival',now(),now(),'Erreur kiosque',1) returning id;
insert into attendance_anomalies(organization_id,employee_id,anomaly_type,status,resolved_by,resolved_at) values (1,1,'open_session','resolved',1,now());
\echo '--- T10 opérateur sans org OK, admin sans org (doit échouer)'
insert into users(name,email,password,role) values ('Op','op@innovtech.cm','h','platform_operator') returning id;
insert into users(name,email,password,role) values ('X','x@x.cm','h','org_admin');
