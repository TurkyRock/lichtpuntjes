<?php
return ['timezone'=>'Europe/Amsterdam','planner_enabled'=>(bool)env('SOCIAL_PLANNER_ENABLED',false),
 'linkedin'=>['enabled'=>(bool)env('LINKEDIN_PUBLISH_ENABLED',false),'organization'=>env('LINKEDIN_ORGANIZATION_ID','147059770'),
   'token'=>env('LINKEDIN_PAGE_ACCESS_TOKEN'),'version'=>env('LINKEDIN_API_VERSION','202609')],
 'slots'=>['daily'=>['time'=>'07:05','label'=>'Daglichtpuntje','intro'=>'Eén van onze lichtpuntjes van de dag'], 'reads'=>['time'=>'20:30','label'=>'Meest gelezen','intro'=>'Eén van onze meest gelezen artikelen van vandaag'], 'likes'=>['time'=>'21:00','label'=>'Meeste lichtpuntjes','intro'=>'Eén van onze meest geliefde artikelen van vandaag']],
 'channels'=>['facebook'=>['label'=>'Facebook','width'=>1200,'height'=>630], 'instagram'=>['label'=>'Instagram','width'=>1080,'height'=>1350], 'linkedin'=>['label'=>'LinkedIn','width'=>1200,'height'=>900], 'tiktok'=>['label'=>'TikTok','width'=>1080,'height'=>1920]],
];
