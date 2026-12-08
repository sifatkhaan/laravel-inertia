import { Link, useForm } from '@inertiajs/react'
import { Alert, Button, Checkbox, Col, Input, InputNumber, Progress, Radio, Row, Select, Upload } from 'antd'
import axios from 'axios';
import { UploadOutlined } from "@ant-design/icons";
import React, { useState } from 'react'
import { useT } from '../../../lib/i18n';
const { TextArea } = Input;

const SURFACES = { paper: 'Paper', canvas: 'Canvas', board: 'Board', wood: 'Wood', metal: 'Metal', other: 'Other' };

function Field({ label, children }) {
  return (
    <label className='block'>
      <span className='block text-sm text-ink-muted mb-1'>{label}</span>
      {children}
    </label>
  );
}

function AddItem({ categories, artists, materials }) {
  const { t } = useT();
  const [uploadProgress, setUploadProgress] = useState(0);
  const [uploading, setUploading] = useState(false);
  const [uploadError, setUploadError] = useState(null);
  const [fileList, setFileList] = useState([]);
  const [videoList, setVideoList] = useState([]);
  const [parentCategoryId, setParentCategoryId] = useState(null);
  const { data, setData, post, errors, processing } = useForm({
    title: '',
    title_bn: '',
    artist_profile_id: null,
    category_id: null,
    price: null,
    stock: 1,
    description: '',
    description_bn: '',
    surface: null,
    orientation: 'landscape',
    width: null,
    height: null,
    depth: null,
    unit: 'inch',
    is_fragile: false,
    material_ids: [],
    image: null,
    video: null,
  })

  const subCategories = categories.find((cat) => cat.id === parentCategoryId)?.children || [];

  const handleImageChange = ({ fileList }) => {
    const latestFile = fileList.slice(-1)[0];
    setFileList(fileList.slice(-1));
    setData('image', latestFile?.originFileObj || null);
  };

  // The image is sent with the form; just mark the antd upload as done.
  const customRequest = ({ onSuccess }) => onSuccess("ok");

  // Upload the video right away and keep only its stored path in the form.
  const handleVideoUpload = async ({ file, fileList }) => {
    if (file.status === 'removed') {
      setVideoList([]);
      setData('video', null);
      return;
    }
    const rawFile = file.originFileObj || file;
    setVideoList(fileList.slice(-1));

    const formData = new FormData();
    formData.append("video", rawFile);

    try {
      setUploading(true);
      setUploadError(null);
      setUploadProgress(0);

      const res = await axios.post("/admin/item/upload-video", formData, {
        onUploadProgress: (progressEvent) => {
          if (progressEvent.total) {
            setUploadProgress(Math.round((progressEvent.loaded * 100) / progressEvent.total));
          }
        }
      });

      setData("video", res.data.path);
    } catch (error) {
      setData("video", null);
      setVideoList([]);
      setUploadError(error.response?.data?.message || t('Video upload failed.'));
    } finally {
      setUploading(false);
    }
  };

  function onSubmit(e) {
    e.preventDefault()
    if (uploading) return;
    post("/admin/item/store", { forceFormData: true });
  }

  const errorList = Object.values(errors);
  const gutter = { xs: 8, sm: 16, md: 24, lg: 32 };

  return (
    <div>
      {errorList.length > 0 && (
        <Alert
          type="error"
          className='mb-4'
          message={<ul className='list-disc pl-4'>{errorList.map((msg) => <li key={msg}>{msg}</li>)}</ul>}
        />
      )}
      {uploadError && <Alert type="error" className='mb-4' message={uploadError} />}
      <form onSubmit={onSubmit} className='block'>
        <Row gutter={[16, 8]} className='mb-4'>
          <Col xs={24} sm={12} lg={6}>
            <Field label={t('Title')}>
              <Input value={data.title} onChange={(e) => setData('title', e.target.value)} placeholder={t('Artwork title')} />
            </Field>
            <Field label={t('Title in Bangla (optional)')}>
              <Input className='mt-1' value={data.title_bn} onChange={(e) => setData('title_bn', e.target.value)} lang="bn" />
            </Field>
          </Col>
          <Col xs={24} sm={12} lg={6}>
            <Field label={t('Artist')}>
              <Select
                showSearch
                optionFilterProp="label"
                className='w-full'
                value={data.artist_profile_id}
                options={artists.map((artist) => ({ value: artist.id, label: artist.display_name }))}
                onChange={(value) => setData('artist_profile_id', value)}
                placeholder={t('Select artist')}
              />
            </Field>
          </Col>
          <Col xs={24} sm={12} lg={6}>
            <Field label={t('Category')}>
              <Select
                className='w-full'
                value={parentCategoryId}
                options={categories.map((category) => ({ value: category.id, label: category.name }))}
                onChange={(value) => {
                  setParentCategoryId(value);
                  setData('category_id', value);
                }}
                placeholder={t('Select category')}
              />
            </Field>
          </Col>
          <Col xs={24} sm={12} lg={6}>
            <Field label={t('Subcategory (optional)')}>
              <Select
                allowClear
                className='w-full'
                value={data.category_id !== parentCategoryId ? data.category_id : null}
                options={subCategories.map((sub) => ({ value: sub.id, label: sub.name }))}
                onChange={(value) => setData('category_id', value ?? parentCategoryId)}
                placeholder={t('Select subcategory')}
              />
            </Field>
          </Col>
        </Row>
        <Row gutter={[16, 8]} className='mb-4'>
          <Col xs={24} sm={12} lg={6}>
            <Field label={t('Price (৳)')}>
              <InputNumber className='w-full' min={0} value={data.price} onChange={(value) => setData('price', value)} />
            </Field>
          </Col>
          <Col xs={24} sm={12} lg={6}>
            <Field label={t('Stock')}>
              <InputNumber className='w-full' min={0} value={data.stock} onChange={(value) => setData('stock', value)} />
            </Field>
          </Col>
          <Col xs={24} sm={12} lg={6}>
            <Field label={t('Surface')}>
              <Select
                allowClear
                className='w-full'
                value={data.surface}
                options={Object.entries(SURFACES).map(([value, label]) => ({ value, label: t(label) }))}
                onChange={(value) => setData('surface', value ?? null)}
                placeholder={t('Paper, canvas…')}
              />
            </Field>
          </Col>
          <Col xs={24} sm={12} lg={6}>
            <Field label={t('Materials')}>
              <Select
                mode="multiple"
                className='w-full'
                value={data.material_ids}
                options={materials.map((m) => ({ value: m.id, label: m.name }))}
                onChange={(value) => setData('material_ids', value)}
                placeholder={t('Ink, watercolor…')}
              />
            </Field>
          </Col>
        </Row>
        <Row gutter={[16, 8]} className='mb-4'>
          <Col xs={12} sm={8} lg={4}>
            <Field label={t('Width')}>
              <InputNumber className='w-full' min={0} value={data.width} onChange={(value) => setData('width', value)} />
            </Field>
          </Col>
          <Col xs={12} sm={8} lg={4}>
            <Field label={t('Height')}>
              <InputNumber className='w-full' min={0} value={data.height} onChange={(value) => setData('height', value)} />
            </Field>
          </Col>
          <Col xs={12} sm={8} lg={4}>
            <Field label={t('Depth (sculpture)')}>
              <InputNumber className='w-full' min={0} value={data.depth} onChange={(value) => setData('depth', value)} />
            </Field>
          </Col>
          <Col xs={12} sm={8} lg={4}>
            <Field label={t('Unit')}>
              <Radio.Group value={data.unit} onChange={(e) => setData('unit', e.target.value)}>
                <Radio value="inch">{t('inch')}</Radio>
                <Radio value="cm">{t('cm')}</Radio>
              </Radio.Group>
            </Field>
          </Col>
          <Col xs={24} sm={12} lg={8}>
            <Field label={t('Shape')}>
              <Radio.Group value={data.orientation} onChange={(e) => setData('orientation', e.target.value)}>
                <Radio value="landscape">{t('Landscape')}</Radio>
                <Radio value="portrait">{t('Portrait')}</Radio>
                <Radio value="square">{t('Square')}</Radio>
              </Radio.Group>
            </Field>
          </Col>
        </Row>
        <Row gutter={[16, 8]}>
          <Col xs={24} sm={12} lg={6}>
            <Field label={t('Image')}>
              <Upload
                listType="picture-card"
                fileList={fileList}
                onChange={handleImageChange}
                customRequest={customRequest}
                showUploadList={{ showPreviewIcon: false }}
                accept="image/*"
              >
                <Button>+</Button>
              </Upload>
            </Field>
          </Col>
          <Col xs={24} lg={10}>
            <Field label={t('Description')}>
              <TextArea rows={4} value={data.description} onChange={(e) => setData('description', e.target.value)} />
            </Field>
            <Field label={t('Description in Bangla (optional)')}>
              <TextArea rows={3} className='mt-1' value={data.description_bn} onChange={(e) => setData('description_bn', e.target.value)} />
            </Field>
            <Checkbox className='mt-2' checked={data.is_fragile} onChange={(e) => setData('is_fragile', e.target.checked)}>
              {t('Fragile (glass frame, sculpture)')}
            </Checkbox>
          </Col>
          <Col xs={24} sm={12} lg={8}>
            <Field label={t('Video (optional)')}>
              <Upload
                beforeUpload={() => false} // upload is handled in handleVideoUpload
                fileList={videoList}
                onChange={handleVideoUpload}
                maxCount={1}
                accept="video/*"
              >
                <Button icon={<UploadOutlined />}>{uploading ? t('Uploading…') : t('Upload video')}</Button>
              </Upload>
              {uploading && (
                <Progress percent={uploadProgress} status={uploadProgress === 100 ? "success" : "active"} />
              )}
            </Field>
          </Col>
        </Row>
        <Row gutter={gutter} className='my-4'>
          <Col span={24} className='flex justify-end gap-2'>
            <Link href='/admin/items'>
              <Button>{t('Cancel')}</Button>
            </Link>
            <Button type="primary" htmlType="submit" loading={processing} disabled={uploading}>{t('Save artwork')}</Button>
          </Col>
        </Row>
      </form>
    </div>
  )
}

export default AddItem
