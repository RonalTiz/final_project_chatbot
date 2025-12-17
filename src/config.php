<?php
return [
  'openai_key' => getenv('OPENAI_API_KEY') ?: '',
  'openai_base' => 'https://api.openai.com/v1/',
  'chat_model' => 'gpt-4.1',
  'embed_model' => 'text-embedding-3-small',
  'tesseract_path' => 'C:\\Program Files\\Tesseract-OCR\\tesseract.exe',
  'pdftoppm_path'  => 'C:\\poppler\\Library\\bin\\pdftoppm.exe',


  // MySQL
  'db_dsn' => 'mysql:host=127.0.0.1;port=3306;dbname=final_project;charset=utf8mb4',
  'db_user' => 'root',
  'db_pass' => '',
];
