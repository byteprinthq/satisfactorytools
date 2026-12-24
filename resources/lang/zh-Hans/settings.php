<?php

return [
    'rights' => '成员可以用 Satisfactory 工具做什么。',
    'right_view' => '查看服务器状态。',
    'right_connect' => '认领、登录、改名并设置玩家密码。',
    'right_saves' => '保存、载入、新建、上传、下载和删除存档。',
    'right_settings' => '修改服务器与游戏设置。',
    'right_console' => '执行游戏控制台命令（还需面板控制台权限）。',
    'right_restart' => '保存并重启（还需面板重启权限）。',
    'eggs' => '此游戏的 Egg',
    'eggs_help' => '留空：按启动命令（FactoryServer）或名称识别，否则仅限所填。',
    'copies' => '每台服务器的安全副本数',
    'copies_help' => '每个服务器保留的副本数上限，旧副本为新副本腾出空间。同时是整局删除时的上限（最多 40）。',
    'copies_mb' => '每台服务器副本空间（MB）',
    'copies_mb_help' => '单个服务器全部副本的总量，位于面板磁盘而非节点。较旧的会腾出空间；放不下的更改会被拒绝。',
    'days' => '副本保留天数',
    'days_help' => '超期副本在下次生成副本时清除。',
];
