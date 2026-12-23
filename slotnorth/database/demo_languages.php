<?php

declare(strict_types=1);

// Demo only. Draft wording of the health history form in three more languages. It was not written or
// checked by a professional translator, so it must never be approved for real patients.

$build = static function (string $title, array $steps, array $texts, array $where, array $since, array $conditions, array $pregnant, string $allergyHelp, array $page): array {
    $questions = [];
    foreach (['preferred_name', 'pronouns', 'contact_name', 'contact_phone', 'help_with', 'where', 'since', 'conditions', 'pregnant', 'medicines', 'allergies', 'goals', 'agree'] as $index => $key) {
        $questions[$key] = ['text' => $texts[$index]];
    }
    $questions['where']['options'] = array_combine(['head', 'neck', 'shoulder', 'arm', 'hand', 'upper_back', 'lower_back', 'hip', 'knee', 'leg', 'foot', 'other'], $where);
    $questions['since']['options'] = array_combine(['week', 'month', 'year', 'longer'], $since);
    $questions['conditions']['options'] = array_combine(['heart', 'pressure', 'diabetes', 'arthritis', 'fracture', 'surgery', 'cancer', 'none'], $conditions);
    $questions['pregnant']['options'] = array_combine(['yes', 'no', 'skip'], $pregnant);
    $questions['allergies']['help'] = $allergyHelp;

    return ['title' => $title, 'steps' => array_combine(['about', 'reason', 'health', 'medicines', 'goals', 'agreement'], $steps), 'questions' => $questions, 'page' => array_combine(SlotNorth\Services\FormContent::PAGE_KEYS, $page)];
};

return [
    'es' => $build(
        'Historia de salud',
        ['Sobre usted', 'Motivo de la visita', 'Salud', 'Medicamentos y alergias', 'Objetivos', 'Declaración'],
        ['Nombre preferido', 'Pronombres', 'Nombre del contacto de emergencia', 'Teléfono del contacto de emergencia', '¿En qué podemos ayudarle?', '¿Dónde lo siente?', '¿Cuándo empezó?', '¿Ha tenido alguno de estos problemas?', '¿Está embarazada o podría estarlo?', 'Medicamentos que toma', 'Alergias', '¿Qué le gustaría poder hacer?', 'Confirmo que estas respuestas son correctas según mi conocimiento.'],
        ['Cabeza', 'Cuello', 'Hombro', 'Brazo o codo', 'Mano o muñeca', 'Parte alta de la espalda', 'Parte baja de la espalda', 'Cadera', 'Rodilla', 'Pierna', 'Pie o tobillo', 'Otra zona'],
        ['Esta semana', 'Este mes', 'Este año', 'Hace más tiempo'],
        ['Problema del corazón', 'Presión arterial alta', 'Diabetes', 'Artritis', 'Hueso roto', 'Cirugía', 'Cáncer', 'Ninguno de estos'],
        ['Sí', 'No', 'Prefiero no decirlo'],
        'Si no tiene ninguna, escriba «ninguna».',
        ['No escriba números de tarjeta de salud, de banco ni de crédito.', 'Guardar y continuar', 'Atrás', 'Guardado', 'No pudimos guardar este paso. Sus respuestas siguen en esta página.', 'Paso {step} de {total}', 'Revise sus respuestas', 'Puede cambiar cualquier respuesta antes de enviar. Después, llame a la clínica.', 'Cambiar', 'Escriba su nombre completo para firmar.', 'Enviar', 'Gracias. {clinic} tiene su formulario.', 'Responda esta pregunta.', 'Elija una opción.', 'Elija todas las que correspondan.', '(opcional)', 'Su nombre completo', 'Sí', 'No', 'Guardando…', 'Hay un problema'],
    ),
    'zh-Hans' => $build(
        '健康史',
        ['关于您', '就诊原因', '健康状况', '药物和过敏', '目标', '确认'],
        ['您希望我们怎么称呼您', '人称代词', '紧急联系人姓名', '紧急联系人电话', '您需要什么帮助？', '哪里不舒服？', '什么时候开始的？', '您有过以下情况吗？', '您是否怀孕或可能怀孕？', '您正在服用的药物', '过敏情况', '您希望能够做到什么？', '我确认，据我所知，以上回答正确无误。'],
        ['头部', '颈部', '肩部', '手臂或肘部', '手或手腕', '上背部', '下背部', '髋部', '膝盖', '腿部', '脚或脚踝', '其他部位'],
        ['本周', '本月', '今年', '更早以前'],
        ['心脏问题', '高血压', '糖尿病', '关节炎', '骨折', '手术', '癌症', '以上都没有'],
        ['是', '否', '不愿透露'],
        '如果没有，请写“无”。',
        ['请勿填写健康卡、银行卡或信用卡号码。', '保存并继续', '返回', '已保存', '无法保存这一步。您的回答仍在本页上。', '第 {step} 步，共 {total} 步', '检查您的回答', '提交前可以修改任何内容。提交后如需修改，请致电诊所。', '修改', '请输入您的全名作为签名。', '提交', '谢谢。{clinic} 已收到您的表格。', '请回答这个问题。', '请选择一项。', '请选择所有适用项。', '（选填）', '您的全名', '是', '否', '正在保存…', '有一个问题'],
    ),
    'pa' => $build(
        'ਸਿਹਤ ਦਾ ਇਤਿਹਾਸ',
        ['ਤੁਹਾਡੇ ਬਾਰੇ', 'ਆਉਣ ਦਾ ਕਾਰਨ', 'ਸਿਹਤ', 'ਦਵਾਈਆਂ ਅਤੇ ਐਲਰਜੀਆਂ', 'ਟੀਚੇ', 'ਪੁਸ਼ਟੀ'],
        ['ਤੁਸੀਂ ਕਿਸ ਨਾਂ ਨਾਲ ਬੁਲਾਏ ਜਾਣਾ ਚਾਹੁੰਦੇ ਹੋ', 'ਪੜਨਾਂਵ', 'ਐਮਰਜੈਂਸੀ ਸੰਪਰਕ ਦਾ ਨਾਂ', 'ਐਮਰਜੈਂਸੀ ਸੰਪਰਕ ਦਾ ਫ਼ੋਨ', 'ਤੁਹਾਨੂੰ ਕਿਸ ਚੀਜ਼ ਲਈ ਮਦਦ ਚਾਹੀਦੀ ਹੈ?', 'ਤੁਹਾਨੂੰ ਇਹ ਕਿੱਥੇ ਮਹਿਸੂਸ ਹੁੰਦਾ ਹੈ?', 'ਇਹ ਕਦੋਂ ਸ਼ੁਰੂ ਹੋਇਆ?', 'ਕੀ ਤੁਹਾਨੂੰ ਇਹਨਾਂ ਵਿੱਚੋਂ ਕੁਝ ਹੋਇਆ ਹੈ?', 'ਕੀ ਤੁਸੀਂ ਗਰਭਵਤੀ ਹੋ, ਜਾਂ ਹੋ ਸਕਦੇ ਹੋ?', 'ਤੁਸੀਂ ਜੋ ਦਵਾਈਆਂ ਲੈਂਦੇ ਹੋ', 'ਐਲਰਜੀਆਂ', 'ਤੁਸੀਂ ਕੀ ਕਰਨ ਦੇ ਯੋਗ ਹੋਣਾ ਚਾਹੁੰਦੇ ਹੋ?', 'ਮੈਂ ਪੁਸ਼ਟੀ ਕਰਦਾ/ਕਰਦੀ ਹਾਂ ਕਿ ਮੇਰੀ ਜਾਣਕਾਰੀ ਅਨੁਸਾਰ ਇਹ ਜਵਾਬ ਸਹੀ ਹਨ।'],
        ['ਸਿਰ', 'ਗਰਦਨ', 'ਮੋਢਾ', 'ਬਾਂਹ ਜਾਂ ਕੂਹਣੀ', 'ਹੱਥ ਜਾਂ ਗੁੱਟ', 'ਪਿੱਠ ਦਾ ਉੱਪਰਲਾ ਹਿੱਸਾ', 'ਪਿੱਠ ਦਾ ਹੇਠਲਾ ਹਿੱਸਾ', 'ਕੁੱਲ੍ਹਾ', 'ਗੋਡਾ', 'ਲੱਤ', 'ਪੈਰ ਜਾਂ ਗਿੱਟਾ', 'ਹੋਰ ਥਾਂ'],
        ['ਇਸ ਹਫ਼ਤੇ', 'ਇਸ ਮਹੀਨੇ', 'ਇਸ ਸਾਲ', 'ਉਸ ਤੋਂ ਪਹਿਲਾਂ'],
        ['ਦਿਲ ਦੀ ਸਮੱਸਿਆ', 'ਹਾਈ ਬਲੱਡ ਪ੍ਰੈਸ਼ਰ', 'ਸ਼ੂਗਰ', 'ਗਠੀਆ', 'ਹੱਡੀ ਟੁੱਟਣਾ', 'ਸਰਜਰੀ', 'ਕੈਂਸਰ', 'ਇਹਨਾਂ ਵਿੱਚੋਂ ਕੋਈ ਨਹੀਂ'],
        ['ਹਾਂ', 'ਨਹੀਂ', 'ਨਹੀਂ ਦੱਸਣਾ ਚਾਹੁੰਦਾ/ਚਾਹੁੰਦੀ'],
        'ਜੇ ਕੋਈ ਨਹੀਂ, ਤਾਂ “ਕੋਈ ਨਹੀਂ” ਲਿਖੋ।',
        ['ਹੈਲਥ ਕਾਰਡ, ਬੈਂਕ ਜਾਂ ਕ੍ਰੈਡਿਟ ਕਾਰਡ ਦਾ ਨੰਬਰ ਨਾ ਲਿਖੋ।', 'ਸੇਵ ਕਰੋ ਅਤੇ ਅੱਗੇ ਵਧੋ', 'ਪਿੱਛੇ', 'ਸੇਵ ਹੋ ਗਿਆ', 'ਅਸੀਂ ਇਹ ਕਦਮ ਸੇਵ ਨਹੀਂ ਕਰ ਸਕੇ। ਤੁਹਾਡੇ ਜਵਾਬ ਅਜੇ ਵੀ ਇਸ ਪੰਨੇ ਤੇ ਹਨ।', 'ਕਦਮ {step} / {total}', 'ਆਪਣੇ ਜਵਾਬ ਦੇਖੋ', 'ਭੇਜਣ ਤੋਂ ਪਹਿਲਾਂ ਤੁਸੀਂ ਕੁਝ ਵੀ ਬਦਲ ਸਕਦੇ ਹੋ। ਉਸ ਤੋਂ ਬਾਅਦ, ਕਿਰਪਾ ਕਰਕੇ ਕਲੀਨਿਕ ਨੂੰ ਫ਼ੋਨ ਕਰੋ।', 'ਬਦਲੋ', 'ਦਸਤਖ਼ਤ ਕਰਨ ਲਈ ਆਪਣਾ ਪੂਰਾ ਨਾਂ ਲਿਖੋ।', 'ਭੇਜੋ', 'ਧੰਨਵਾਦ। {clinic} ਨੂੰ ਤੁਹਾਡਾ ਫਾਰਮ ਮਿਲ ਗਿਆ ਹੈ।', 'ਕਿਰਪਾ ਕਰਕੇ ਇਸ ਸਵਾਲ ਦਾ ਜਵਾਬ ਦਿਓ।', 'ਇੱਕ ਚੁਣੋ।', 'ਜੋ ਵੀ ਲਾਗੂ ਹੋਵੇ ਚੁਣੋ।', '(ਮਰਜ਼ੀ ਅਨੁਸਾਰ)', 'ਤੁਹਾਡਾ ਪੂਰਾ ਨਾਂ', 'ਹਾਂ', 'ਨਹੀਂ', 'ਸੇਵ ਹੋ ਰਿਹਾ ਹੈ…', 'ਇੱਕ ਸਮੱਸਿਆ ਹੈ'],
    ),
];
