<?php

defined( 'ABSPATH' ) || exit;

function vgarco_fields_tin_tuc(): array {
	$f = vgarco_field_builder( 'tin_tuc' );

	return array(
		'key'                   => 'group_vg_tin_tuc',
		'title'                 => 'Thông tin bài viết',
		'fields'                => array(
			$f(
				'nhan_chu_de',
				'Nhãn chủ đề',
				'text',
				'translate',
				array(
					'maxlength'    => 40,
					'instructions' => 'Nhãn nhỏ viết hoa trên tiêu đề, ví dụ: Góc nhìn chuyên môn.',
				)
			),
			$f(
				'chu_thich_anh',
				'Chú thích ảnh đầu bài',
				'text',
				'translate',
				array( 'instructions' => 'Hiển thị dưới ảnh đầu bài và dùng làm văn bản thay thế (alt).' )
			),
			$f(
				'doan_dan',
				'Đoạn dẫn',
				'textarea',
				'translate',
				array(
					'rows'         => 3,
					'instructions' => 'Đoạn mở đầu in lớn, đặt trước nội dung chính.',
				)
			),
		),
		'location'              => vgarco_location_post_type( 'tin_tuc' ),
		'menu_order'            => 0,
		'position'              => 'normal',
		'style'                 => 'default',
		'label_placement'       => 'top',
		'instruction_placement' => 'label',
		'active'                => true,
	);
}

function vgarco_fields_tin_tuc_khen(): array {
	$f = vgarco_field_builder( 'tin_tuc_khen' );
	$g = vgarco_field_builder( 'tin_tuc_khen_anh' );

	return array(
		'key'                   => 'group_vg_tin_tuc_khen',
		'title'                 => 'Khen thưởng, vinh danh',
		'fields'                => array(
			$f(
				'khen_huong_dan',
				'Cách dùng',
				'message',
				'ignore',
				array( 'message' => 'Chỉ điền phần này khi bài thuộc chuyên mục Khen thưởng, vinh danh. Có ảnh bằng khen thì bài hiện dạng danh sách ảnh, không cần viết nội dung. Tiêu đề bài là tên bằng khen; ngày đăng là ngày nhận (hiện dạng tháng.năm).' )
			),
			$f(
				'khen_du_an',
				'Dự án được khen tặng',
				'post_object',
				'copy',
				array(
					'post_type'     => array( 'du_an' ),
					'return_format' => 'id',
					'allow_null'    => 1,
					'ui'            => 1,
					'instructions'  => 'Hiện thẻ dự án (ảnh thẻ, tên, địa điểm, thời gian) bên cạnh bằng khen, bấm vào sang trang dự án. Để trống nếu bằng khen không gắn với dự án nào.',
				)
			),
			$f(
				'khen_ghi_chu',
				'Ghi chú ngắn',
				'textarea',
				'translate',
				array(
					'rows'         => 2,
					'maxlength'    => 240,
					'instructions' => 'Một hai câu dưới tên bằng khen, ví dụ: cơ quan trao, số quyết định. Tối đa 240 ký tự.',
				)
			),
			$f(
				'khen_anh',
				'Ảnh bằng khen',
				'repeater',
				'translate',
				array(
					'layout'       => 'table',
					'min'          => 0,
					'max'          => 12,
					'button_label' => 'Thêm ảnh',
					'instructions' => 'Tối đa 12 ảnh, kéo để đổi thứ tự. Ảnh chụp hoặc scan thẳng, cắt sát mép giấy; ảnh dọc hay ngang đều được, website không cắt ảnh.',
					'sub_fields'   => array(
						$g(
							'anh',
							'Ảnh',
							'image',
							'copy',
							array(
								'required'      => 1,
								'return_format' => 'id',
								'preview_size'  => 'medium',
								'library'       => 'all',
							)
						),
						$g(
							'chu_thich',
							'Chú thích',
							'text',
							'translate',
							array(
								'maxlength'   => 60,
								'placeholder' => 'Ví dụ: Bản dịch tiếng Việt',
							)
						),
					),
				)
			),
		),
		'location'              => vgarco_location_post_type( 'tin_tuc' ),
		'menu_order'            => 1,
		'position'              => 'normal',
		'style'                 => 'default',
		'label_placement'       => 'top',
		'instruction_placement' => 'label',
		'active'                => true,
	);
}
