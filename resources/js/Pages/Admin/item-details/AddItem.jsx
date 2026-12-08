import { Link, useForm } from '@inertiajs/react'
import { Alert, Button, Checkbox, Col, Input, InputNumber, Progress, Radio, Row, Select, Upload } from 'antd'
import axios from 'axios';
import { UploadOutlined } from "@ant-design/icons";
import React, { useState } from 'react'
const { TextArea } = Input;

const SURFACES = ['paper', 'canvas', 'board', 'wood', 'metal', 'other'];

function Field({ label, children }) {
  return (
    <label className='block'>
      <span className='block text-sm text-gray-600 mb-1'>{label}</span>
      {children}
    </label>
  );
}

function AddItem({ categories, artists, materials }) {
  const [uploadProgress, setUploadProgress] = useState(0);
  const [uploading, setUploading] = useState(false);
  const [uploadError, setUploadError] = useState(null);
  const [fileList, setFileList] = useState([]);
  const [videoList, setVideoList] = useState([]);
  const [parentCategoryId, setParentCategoryId] = useState(null);
  const { data, setData, post, errors, processing } = useForm({
    title: '',
    artist_profile_id: null,
    category_id: null,
    price: null,
    stock: 1,
    description: '',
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
      setUploadError(error.response?.data?.message || 'Video upload failed');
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
        <Row gutter={gutter} className='mb-4'>
          <Col span={6}>
            <Field label="Title">
              <Input value={data.title} onChange={(e) => setData('title', e.target.value)} placeholder='Artwork title' />
            </Field>
          </Col>
          <Col span={6}>
            <Field label="Artist">
              <Select
                showSearch
                optionFilterProp="label"
                className='w-full'
                value={data.artist_profile_id}
                options={artists.map((artist) => ({ value: artist.id, label: artist.display_name }))}
                onChange={(value) => setData('artist_profile_id', value)}
                placeholder='Select artist'
              />
            </Field>
          </Col>
          <Col span={6}>
            <Field label="Category">
              <Select
                className='w-full'
                value={parentCategoryId}
                options={categories.map((category) => ({ value: category.id, label: category.name }))}
                onChange={(value) => {
                  setParentCategoryId(value);
                  setData('category_id', value);
                }}
                placeholder='Select category'
              />
            </Field>
          </Col>
          <Col span={6}>
            <Field label="Subcategory (optional)">
              <Select
                allowClear
                className='w-full'
                value={data.category_id !== parentCategoryId ? data.category_id : null}
                options={subCategories.map((sub) => ({ value: sub.id, label: sub.name }))}
                onChange={(value) => setData('category_id', value ?? parentCategoryId)}
                placeholder='Select subcategory'
              />
            </Field>
          </Col>
        </Row>
        <Row gutter={gutter} className='mb-4'>
          <Col span={6}>
            <Field label="Price (৳)">
              <InputNumber className='w-full' min={0} value={data.price} onChange={(value) => setData('price', value)} />
            </Field>
          </Col>
          <Col span={6}>
            <Field label="Stock">
              <InputNumber className='w-full' min={0} value={data.stock} onChange={(value) => setData('stock', value)} />
            </Field>
          </Col>
          <Col span={6}>
            <Field label="Surface">
              <Select
                allowClear
                className='w-full'
                value={data.surface}
                options={SURFACES.map((s) => ({ value: s, label: s.charAt(0).toUpperCase() + s.slice(1) }))}
                onChange={(value) => setData('surface', value ?? null)}
                placeholder='Paper, canvas…'
              />
            </Field>
          </Col>
          <Col span={6}>
            <Field label="Materials">
              <Select
                mode="multiple"
                className='w-full'
                value={data.material_ids}
                options={materials.map((m) => ({ value: m.id, label: m.name }))}
                onChange={(value) => setData('material_ids', value)}
                placeholder='Ink, watercolor…'
              />
            </Field>
          </Col>
        </Row>
        <Row gutter={gutter} className='mb-4'>
          <Col span={4}>
            <Field label="Width">
              <InputNumber className='w-full' min={0} value={data.width} onChange={(value) => setData('width', value)} />
            </Field>
          </Col>
          <Col span={4}>
            <Field label="Height">
              <InputNumber className='w-full' min={0} value={data.height} onChange={(value) => setData('height', value)} />
            </Field>
          </Col>
          <Col span={4}>
            <Field label="Depth (sculpture)">
              <InputNumber className='w-full' min={0} value={data.depth} onChange={(value) => setData('depth', value)} />
            </Field>
          </Col>
          <Col span={4}>
            <Field label="Unit">
              <Radio.Group value={data.unit} onChange={(e) => setData('unit', e.target.value)}>
                <Radio value="inch">inch</Radio>
                <Radio value="cm">cm</Radio>
              </Radio.Group>
            </Field>
          </Col>
          <Col span={8}>
            <Field label="Mode">
              <Radio.Group value={data.orientation} onChange={(e) => setData('orientation', e.target.value)}>
                <Radio value="landscape">Landscape</Radio>
                <Radio value="portrait">Portrait</Radio>
                <Radio value="square">Square</Radio>
              </Radio.Group>
            </Field>
          </Col>
        </Row>
        <Row gutter={gutter}>
          <Col span={6}>
            <Field label="Image">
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
          <Col span={10}>
            <Field label="Description">
              <TextArea rows={4} value={data.description} onChange={(e) => setData('description', e.target.value)} />
            </Field>
            <Checkbox className='mt-2' checked={data.is_fragile} onChange={(e) => setData('is_fragile', e.target.checked)}>
              Fragile (glass frame, sculpture)
            </Checkbox>
          </Col>
          <Col span={8}>
            <Field label="Video (optional)">
              <Upload
                beforeUpload={() => false} // upload is handled in handleVideoUpload
                fileList={videoList}
                onChange={handleVideoUpload}
                maxCount={1}
                accept="video/*"
              >
                <Button icon={<UploadOutlined />}>{uploading ? "Uploading..." : "Upload Video"}</Button>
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
              <button type="button" className="bg-red-500 px-6 py-2 text-white rounded-md">Close</button>
            </Link>
            <button type="submit" className="bg-green-500 px-6 py-2 text-white rounded-md" disabled={processing || uploading}>Save</button>
          </Col>
        </Row>
      </form>
    </div>
  )
}

export default AddItem
