-- Fictional demo translations. Remove with cron/cli.php demo:purge.
SET NAMES utf8mb4;
INSERT INTO demo_translations (source_locale, source_text, english_text, outcome) VALUES
('fr-CA','J''ai mal au bas du dos depuis deux semaines.','My lower back has hurt for two weeks.','success'),
('fr-CA','Je suis tombé sur la glace en janvier.','I fell on the ice in January.','success'),
('fr-CA','La douleur est pire le matin.','The pain is worse in the morning.','success'),
('es','Me duele el hombro cuando levanto el brazo.','My shoulder hurts when I raise my arm.','success'),
('es','Trabajo sentada ocho horas al día.','I work sitting down eight hours a day.','success'),
('es','Quiero volver a jugar fútbol.','I want to play soccer again.','success'),
('zh-Hans','我的脖子很僵硬。','My neck is very stiff.','success'),
('zh-Hans','我走楼梯时膝盖疼。','My knee hurts when I use the stairs.','success'),
('pa','ਮੇਰੇ ਗੋਡੇ ਵਿੱਚ ਦਰਦ ਹੈ।','I have pain in my knee.','success'),
('pa','ਮੈਂ ਟਰੱਕ ਚਲਾਉਂਦਾ ਹਾਂ।','I drive a truck.','success'),
('fr-CA','[demo: service indisponible]','','failure'),
('es','[demo: respuesta lenta]','Slow response example.','delay');
